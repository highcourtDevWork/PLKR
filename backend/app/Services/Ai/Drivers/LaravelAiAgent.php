<?php

namespace App\Services\Ai\Drivers;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/** A laravel/ai agent built per request: system prompt, prior turns and an output cap. */
class LaravelAiAgent implements Agent, Conversational
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     */
    public function __construct(
        private string $instructions,
        private array $history,
        private int $maxTokens,
    ) {}

    public function instructions(): string
    {
        return $this->instructions;
    }

    /** @return list<Message> */
    public function messages(): iterable
    {
        return $this->history;
    }

    /** Read by laravel/ai's TextGenerationOptions::forAgent(). */
    public function maxTokens(): int
    {
        return $this->maxTokens;
    }
}
