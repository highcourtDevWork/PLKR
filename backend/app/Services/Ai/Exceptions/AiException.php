<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

/**
 * Base of the AI domain errors. Rendered in bootstrap/app.php as { message } with status().
 * In a queued generation the message becomes the generation's `error`.
 */
abstract class AiException extends RuntimeException
{
    abstract public function status(): int;

    /** @return array<string, string> */
    public function headers(): array
    {
        return [];
    }

    /** @return array<string, mixed> extra fields of the JSON error body */
    public function extra(): array
    {
        return [];
    }
}
