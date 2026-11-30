<?php

namespace App\Services\Ai;

/**
 * A JSON reply decoded to an array. `data` is [] when the model returned nothing decodable:
 * callers validate it strictly and never trust its shape.
 */
readonly class StructuredResponse extends LlmResponse
{
    /**
     * @param  array<mixed>  $data
     */
    public function __construct(
        public array $data,
        int $inputTokens,
        int $outputTokens,
        string $provider,
        string $model,
        ?string $finishReason = null,
    ) {
        parent::__construct((string) json_encode($data), $inputTokens, $outputTokens, $provider, $model, $finishReason);
    }
}
