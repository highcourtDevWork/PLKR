<?php

namespace App\Services\Ai\Exceptions;

class AiBudgetExceeded extends AiException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('You have used your daily AI budget. It resets at midnight in your timezone.');
    }

    public function status(): int
    {
        return 429;
    }

    public function headers(): array
    {
        return ['Retry-After' => (string) $this->retryAfter];
    }

    public function extra(): array
    {
        return ['retry_after' => $this->retryAfter];
    }
}
