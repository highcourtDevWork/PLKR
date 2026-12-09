<?php

use App\Services\Ai\Drivers\LaravelAiClient;
use App\Services\Ai\Exceptions\AiNotConfigured;
use App\Services\Ai\Exceptions\AiRequestFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * The real driver over laravel/ai's Anthropic gateway, with the HTTP layer faked: no network, no real key.
 */
beforeEach(function () {
    config(['ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.url' => 'https://anthropic.test/v1']);
    $this->client = new LaravelAiClient('anthropic', 'claude-opus-5-5');
});

function anthropicReply(string $text, string $stop = 'end_turn'): array
{
    return [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => $stop,
        'usage' => ['input_tokens' => 42, 'output_tokens' => 7],
    ];
}

it('sends system prompt, history and the new turn, and maps the reply', function () {
    Http::fake(['anthropic.test/*' => Http::response(anthropicReply('Hello there'))]);

    $response = $this->client->chat('Be brief.', [
        LlmMessage::user('Hi'),
        LlmMessage::assistant('Hello!'),
        LlmMessage::user('What is a queue?'),
    ], new LlmOptions(maxTokens: 512, timeout: 30));

    expect($response->text)->toBe('Hello there')
        ->and($response->inputTokens)->toBe(42)
        ->and($response->outputTokens)->toBe(7)
        ->and($response->provider)->toBe('anthropic')
        ->and($response->model)->toBe('claude-opus-5-5')
        ->and($response->finishReason)->toBe('stop');

    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://anthropic.test/v1/messages'
            && $request->hasHeader('x-api-key', 'test-key')
            && $body['model'] === 'claude-opus-5-5'
            && $body['max_tokens'] === 512
            && $body['system'] === 'Be brief.'
            && count($body['messages']) === 3
            && $body['messages'][0]['role'] === 'user'
            && $body['messages'][1]['role'] === 'assistant'
            && json_encode($body['messages'][2]) !== false && str_contains(json_encode($body['messages'][2]), 'What is a queue?');
    });
});

it('decodes structured output and sends the JSON schema', function () {
    Http::fake(['anthropic.test/*' => Http::response(anthropicReply('{"cards":[{"front":"Q","back":"A"}]}'))]);

    $response = $this->client->structured('Make cards.', [LlmMessage::user('Topic: queues')], fn (JsonSchema $s) => [
        'cards' => $s->array()->required()->items($s->object([
            'front' => $s->string()->required(),
            'back' => $s->string()->required(),
        ])),
    ], new LlmOptions);

    expect($response->data)->toBe(['cards' => [['front' => 'Q', 'back' => 'A']]])
        ->and($response->inputTokens)->toBe(42);
    Http::assertSent(fn (Request $request) => str_contains(json_encode($request->data()), '"cards"'));
});

it('returns an empty array when the structured output is not JSON', function () {
    Http::fake(['anthropic.test/*' => Http::response(anthropicReply('I cannot do that.'))]);

    $response = $this->client->structured('x', [LlmMessage::user('y')], fn (JsonSchema $s) => ['a' => $s->string()], new LlmOptions);

    expect($response->data)->toBe([]);
});

it('turns provider errors and timeouts into AiRequestFailed', function (mixed $fake) {
    Http::fake(['anthropic.test/*' => $fake]);

    $this->client->chat('x', [LlmMessage::user('y')], new LlmOptions);
})->throws(AiRequestFailed::class, 'AI request failed.')->with([
    'server error' => [fn () => Http::response(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'boom']], 500)],
    'invalid key' => [fn () => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'bad key']], 401)],
    'bad request' => [fn () => Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'no']], 400)],
    'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
]);

it('is not configured without a key and never calls the provider', function () {
    config(['ai.providers.anthropic.key' => null]);
    Http::fake();

    expect($this->client->isConfigured())->toBeFalse();
    expect(fn () => $this->client->chat('x', [LlmMessage::user('y')], new LlmOptions))->toThrow(AiNotConfigured::class);
    Http::assertNothingSent();
});

it('uses a local Ollama model without a key, with the JSON schema as the response format', function () {
    config(['ai.providers.ollama.key' => '', 'ai.providers.ollama.url' => 'http://ollama.test:11434']);
    $client = new LaravelAiClient('ollama', 'qwen2.5:7b');
    Http::fake(['ollama.test:11434/*' => Http::response([
        'model' => 'qwen2.5:7b', 'message' => ['role' => 'assistant', 'content' => '{"cards":[{"front":"Q","back":"A"}]}'],
        'done' => true, 'done_reason' => 'stop', 'prompt_eval_count' => 30, 'eval_count' => 12,
    ])]);

    $response = $client->structured('Make cards.', [LlmMessage::user('Topic: queues')], fn (JsonSchema $s) => [
        'cards' => $s->array()->required()->items($s->object(['front' => $s->string()->required(), 'back' => $s->string()->required()])),
    ], new LlmOptions);

    expect($client->isConfigured())->toBeTrue()
        ->and($response->data)->toBe(['cards' => [['front' => 'Q', 'back' => 'A']]])
        ->and($response->inputTokens)->toBe(30)
        ->and($response->outputTokens)->toBe(12);
    Http::assertSent(fn (Request $request) => $request->url() === 'http://ollama.test:11434/api/chat'
        && $request->data()['model'] === 'qwen2.5:7b'
        && is_array($request->data()['format'] ?? null));

    config(['ai.providers.ollama.url' => '']);
    expect($client->isConfigured())->toBeFalse();
});

it('needs a key for OpenAI', function () {
    $client = new LaravelAiClient('openai', 'any-model');

    config(['ai.providers.openai.key' => null]);
    expect($client->isConfigured())->toBeFalse();

    config(['ai.providers.openai.key' => 'test-key']);
    expect($client->isConfigured())->toBeTrue();
});

it('requires the last message to be the user turn', function () {
    $this->client->chat('x', [LlmMessage::assistant('y')], new LlmOptions);
})->throws(InvalidArgumentException::class);

it('uses Gemini with GEMINI_API_KEY and sends JSON schema for structured output', function () {
    config(['ai.providers.gemini.key' => null, 'ai.providers.gemini.url' => 'https://gemini.test/v1beta/']);
    $client = new LaravelAiClient('gemini', 'gemini-3.1-flash-lite');
    expect($client->isConfigured())->toBeFalse();

    config(['ai.providers.gemini.key' => 'test-gemini-key']);
    expect($client->isConfigured())->toBeTrue();

    Http::fake(['gemini.test/*' => Http::response([
        'id' => 'int_1',
        'status' => 'completed',
        'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"questions":[{"stem":"Rewrite this sentence."}]}']]],
        ],
        'usage' => ['total_input_tokens' => 55, 'total_output_tokens' => 14],
    ])]);

    $response = $client->structured('Write English questions.', [LlmMessage::user('Topic: Business Emails')], fn (JsonSchema $s) => [
        'questions' => $s->array()->required()->items($s->object([
            'stem' => $s->string()->required(),
        ])->withoutAdditionalProperties()),
    ], new LlmOptions(maxTokens: 1024, timeout: 45));

    expect($response->data)->toBe(['questions' => [['stem' => 'Rewrite this sentence.']]])
        ->and($response->inputTokens)->toBe(55)
        ->and($response->outputTokens)->toBe(14)
        ->and($response->provider)->toBe('gemini')
        ->and($response->model)->toBe('gemini-3.1-flash-lite')
        ->and($response->finishReason)->toBe('stop');

    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://gemini.test/v1beta/interactions'
            && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && $body['model'] === 'gemini-3.1-flash-lite'
            && $body['system_instruction'] === 'Write English questions.'
            && ($body['response_format']['mime_type'] ?? null) === 'application/json'
            && is_array($body['response_format']['schema'] ?? null);
    });
});
