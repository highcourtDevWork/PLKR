<?php

namespace App\Services\Ai\Exceptions;

use Throwable;

/** The provider returned an error, timed out or could not be reached. The cause is logged, not shown. */
class AiRequestFailed extends AiException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('AI request failed.', 0, $previous);
    }

    public function status(): int
    {
        return 502;
    }
}
