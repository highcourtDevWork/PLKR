<?php

namespace App\Services\Ai\Exceptions;

class AiNotConfigured extends AiException
{
    public function __construct()
    {
        parent::__construct('AI is not configured.');
    }

    public function status(): int
    {
        return 503;
    }
}
