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
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\AiException as SdkAiException;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Driver over the official Laravel AI SDK (laravel/ai). Provider credentials come from config/ai.php
 * (ANTHROPIC_API_KEY); provider and model from config/learnos_ai.php.
 */
class LaravelAiClient implements LlmClient
{
    public function __construct(
        private string $provider,
        private string $model,
    ) {}

    public function isConfigured(): bool
    {
        $setting = in_array($this->provider, (array) config('learnos_ai.keyless_providers'), true) ? 'url' : 'key';

        return filled(config("ai.providers.{$this->provider}.{$setting}"));
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function chat(string $system, array $messages, LlmOptions $options): LlmResponse
    {
        [$history, $prompt] = $this->split($messages);
        $response = $this->send(new LaravelAiAgent($system, $history, $options->maxTokens), $prompt, $options);

        return new LlmResponse(
            $response->text,
            $response->usage->inputTokens,
            $response->usage->outputTokens,
            $this->provider,
            $response->meta->model ?: $this->model,
            $this->finishReason($response),
        );
    }

    public function structured(string $system, array $messages, Closure $schema, LlmOptions $options): StructuredResponse
    {
        [$history, $prompt] = $this->split($messages);
        $response = $this->send(new LaravelAiStructuredAgent($system, $history, $options->maxTokens, $schema), $prompt, $options);

        return new StructuredResponse(
            $response instanceof StructuredAgentResponse ? $response->structured : [],
            $response->usage->inputTokens,
            $response->usage->outputTokens,
            $this->provider,
            $response->meta->model ?: $this->model,
            $this->finishReason($response),
        );
    }

    private function send(LaravelAiAgent $agent, string $prompt, LlmOptions $options): AgentResponse
    {
        if (! $this->isConfigured()) {
            throw new AiNotConfigured;
        }

        try {
            return $agent->prompt($prompt, provider: $this->provider, model: $this->model, timeout: $options->timeout);
        } catch (SdkAiException|HttpClientException $e) {
            // Provider errors, rate limits, invalid keys and timeouts (ConnectionException). Never shown to the user.
            Log::warning('AI provider request failed', ['provider' => $this->provider, 'model' => $this->model, 'error' => $e->getMessage()]);

            throw new AiRequestFailed($e);
        }
    }

    /**
     * laravel/ai takes the prior turns from the agent and the new user turn as the prompt.
     *
     * @param  list<LlmMessage>  $messages
     * @return array{list<Message>, string}
     */
    private function split(array $messages): array
    {
        $last = array_pop($messages);
        if ($last === null || $last->role !== 'user') {
            throw new InvalidArgumentException('The last message must be the user turn.');
        }

        $history = array_map(fn (LlmMessage $m): Message => $m->role === 'assistant'
            ? new AssistantMessage($m->content)
            : new UserMessage($m->content), $messages);

        return [$history, $last->content];
    }

    private function finishReason(AgentResponse $response): ?string
    {
        $step = $response->steps->last();

        return $step instanceof Step ? $step->finishReason->value : null;
    }
}
