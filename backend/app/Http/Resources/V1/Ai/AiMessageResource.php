<?php

namespace App\Http\Resources\V1\Ai;

use App\Models\AiMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiMessage
 */
class AiMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role,
            'content' => $this->content,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'finish_reason' => $this->meta['finish_reason'] ?? null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
