<?php

namespace App\Services\Ai;

/** One turn sent to the model. The system prompt is passed separately. */
final readonly class LlmMessage
{
    public function __construct(
        public string $role, // user | assistant
        public string $content,
    ) {}

    public static function user(string $content): self
    {
        return new self('user', $content);
    }

    public static function assistant(string $content): self
    {
        return new self('assistant', $content);
    }
}
