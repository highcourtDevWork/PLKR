<?php

namespace App\Http\Resources\V1\Ai;

use App\Models\AiConversation;
use App\Models\Note;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation. `context` needs the `context` relation loaded; `messages` appear on show only.
 *
 * @mixin AiConversation
 */
class AiConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose,
            'title' => $this->title,
            'context_type' => $this->context_type,
            'context_id' => $this->context_id,
            // null when there is no context or it was deleted
            'context' => $this->when($this->relationLoaded('context'), fn () => $this->context instanceof Topic || $this->context instanceof Note
                ? ['type' => $this->context_type, 'id' => $this->context->id, 'title' => $this->context->title]
                : null),
            'provider' => $this->provider,
            'model' => $this->model,
            'messages' => AiMessageResource::collection($this->whenLoaded('messages')),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
