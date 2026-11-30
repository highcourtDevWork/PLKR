<?php

namespace App\Services\Ai\Drivers;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Messages\Message;

/** An agent whose reply is a JSON object matching the given schema (Anthropic: native JSON schema output). */
class LaravelAiStructuredAgent extends LaravelAiAgent implements HasStructuredOutput
{
    /**
     * @param  list<Message>  $history
     */
    public function __construct(string $instructions, array $history, int $maxTokens, private Closure $schema)
    {
        parent::__construct($instructions, $history, $maxTokens);
    }

    public function schema(JsonSchema $schema): array
    {
        return ($this->schema)($schema);
    }
}
