<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Exceptions\AiNotConfigured;
use App\Services\Ai\Exceptions\AiRequestFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\LlmResponse;
use App\Services\Ai\StructuredResponse;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The only way the app talks to a language model. Drivers: LaravelAiClient (laravel/ai SDK) and
 * FakeLlmClient (tests). Bound in AppServiceProvider from config('learnos_ai.driver').
 */
interface LlmClient
{
    /** True when the provider has credentials. */
    public function isConfigured(): bool;

    public function provider(): string;

    public function model(): string;

    /**
     * @param  list<LlmMessage>  $messages  oldest first; the last one is the user's turn
     *
     * @throws AiNotConfigured
     * @throws AiRequestFailed provider error or timeout
     */
    public function chat(string $system, array $messages, LlmOptions $options): LlmResponse;

    /**
     * @param  list<LlmMessage>  $messages  oldest first; the last one is the user's turn
     * @param  Closure(JsonSchema): array<string, Type>  $schema  the properties of the top-level object
     *
     * @throws AiNotConfigured
     * @throws AiRequestFailed provider error or timeout
     */
    public function structured(string $system, array $messages, Closure $schema, LlmOptions $options): StructuredResponse;
}
