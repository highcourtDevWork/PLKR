<?php

namespace App\Services\Ai\Exceptions;

/**
 * A queued generation can't complete: the model's output failed validation, or its subject is gone.
 * The message is stored as the generation's `error` and shown to the user.
 */
class GenerationFailed extends AiException
{
    public function status(): int
    {
        return 502;
    }
}
