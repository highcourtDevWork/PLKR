<?php

namespace App\Services\Ai;

/** A text reply with its usage. */
readonly class LlmResponse
{
    public function __construct(
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
        public string $provider,
        public string $model,
        public ?string $finishReason = null,
    ) {}

    public function totalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }
}
