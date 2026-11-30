<?php

namespace App\Services\Ai;

final readonly class LlmOptions
{
    public function __construct(
        public int $maxTokens = 2048,
        public int $timeout = 60,
    ) {}

    /** Options for a synchronous request (explain, chat). */
    public static function sync(): self
    {
        return new self((int) config('learnos_ai.max_tokens.chat'), (int) config('learnos_ai.timeout.sync'));
    }

    /** Options for a queued generation. */
    public static function queued(): self
    {
        return new self((int) config('learnos_ai.max_tokens.generation'), (int) config('learnos_ai.timeout.queued'));
    }
}
