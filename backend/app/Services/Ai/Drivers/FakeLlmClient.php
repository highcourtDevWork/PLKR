<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\AiNotConfigured;
use App\Services\Ai\Exceptions\AiRequestFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\LlmResponse;
use App\Services\Ai\StructuredResponse;
use Closure;
use Illuminate\Support\Arr;
use LogicException;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Test double: replies come from a queue of canned responses, every call is recorded.
 *
 *   $fake = FakeLlmClient::bind()->respondWith('Hello')->respondWithJson(['cards' => [...]]);
 *   ...
 *   $fake->assertCalledTimes(2);
 *   expect($fake->lastPrompt())->toContain('Eager loading');
 */
class FakeLlmClient implements LlmClient
{
    /** @var list<string|array<mixed>|RuntimeException> */
    private array $queue = [];

    /** @var list<array{method: string, system: string, messages: list<LlmMessage>, options: LlmOptions}> */
    private array $calls = [];

    private bool $configured = true;

    public function __construct(
        private int $inputTokens = 100,
        private int $outputTokens = 50,
    ) {}

    /** Creates a fake and binds it as the LlmClient. */
    public static function bind(): self
    {
        $fake = new self;
        app()->instance(LlmClient::class, $fake);

        return $fake;
    }

    public function respondWith(string ...$texts): self
    {
        array_push($this->queue, ...$texts);

        return $this;
    }

    /**
     * @param  array<mixed>  $data  returned by structured() as-is (may be deliberately invalid)
     */
    public function respondWithJson(array $data): self
    {
        $this->queue[] = $data;

        return $this;
    }

    /** The next call fails like a provider error or timeout. */
    public function failNext(): self
    {
        $this->queue[] = new RuntimeException('Simulated provider failure');

        return $this;
    }

    public function withUsage(int $inputTokens, int $outputTokens): self
    {
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;

        return $this;
    }

    public function unconfigured(): self
    {
        $this->configured = false;

        return $this;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-model';
    }

    public function chat(string $system, array $messages, LlmOptions $options): LlmResponse
    {
        $next = $this->next('chat', $system, $messages, $options);
        $text = is_array($next) ? (string) json_encode($next) : $next;

        return new LlmResponse($text, $this->inputTokens, $this->outputTokens, 'fake', 'fake-model', 'stop');
    }

    public function structured(string $system, array $messages, Closure $schema, LlmOptions $options): StructuredResponse
    {
        $next = $this->next('structured', $system, $messages, $options);
        // A text reply stands for output that isn't valid JSON: decoded like the SDK does, to [] when it fails.
        $data = is_array($next) ? $next : (is_array($decoded = json_decode($next, true)) ? $decoded : []);

        return new StructuredResponse($data, $this->inputTokens, $this->outputTokens, 'fake', 'fake-model', 'stop');
    }

    /**
     * @param  list<LlmMessage>  $messages
     * @return string|array<mixed>
     */
    private function next(string $method, string $system, array $messages, LlmOptions $options): string|array
    {
        if (! $this->configured) {
            throw new AiNotConfigured;
        }

        $this->calls[] = compact('method', 'system', 'messages', 'options');
        $next = array_shift($this->queue) ?? throw new LogicException('FakeLlmClient has no response queued.');

        if ($next instanceof RuntimeException) {
            throw new AiRequestFailed($next);
        }

        return $next;
    }

    /** @return list<array{method: string, system: string, messages: list<LlmMessage>, options: LlmOptions}> */
    public function calls(): array
    {
        return $this->calls;
    }

    /** Everything the model saw in the last call: system prompt and every message. */
    public function lastPrompt(): string
    {
        $call = Arr::last($this->calls) ?? throw new LogicException('FakeLlmClient was not called.');

        return $call['system']."\n\n".implode("\n\n", array_map(fn (LlmMessage $m) => "[{$m->role}] {$m->content}", $call['messages']));
    }

    /** @return list<LlmMessage> */
    public function lastMessages(): array
    {
        return (Arr::last($this->calls) ?? throw new LogicException('FakeLlmClient was not called.'))['messages'];
    }

    public function assertCalledTimes(int $times): void
    {
        Assert::assertCount($times, $this->calls, 'Unexpected number of LLM calls.');
    }

    public function assertNotCalled(): void
    {
        $this->assertCalledTimes(0);
    }
}
