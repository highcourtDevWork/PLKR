<?php

namespace App\Http\Resources\V1\Ai;

use App\Models\AiGeneration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiGeneration
 */
class AiGenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'status' => $this->status,
            'topic_id' => $this->topic_id,
            // null when there is no topic or it was deleted
            'topic' => $this->when($this->relationLoaded('topic'), fn () => $this->topic
                ? ['id' => $this->topic->id, 'title' => $this->topic->title]
                : null),
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'params' => (object) $this->params,
            'output' => $this->output,
            'error' => $this->error,
            'provider' => $this->provider,
            'model' => $this->model,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
        ];
    }
}
