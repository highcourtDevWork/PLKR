<?php

namespace App\Http\Resources\V1\English;

use App\Models\PracticeSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PracticeSubmission
 */
class PracticeSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'prompt' => $this->prompt ? new PracticePromptResource($this->prompt) : null,
            'response_text' => $this->response_text,
            'is_spoken' => $this->is_spoken,
            'score' => $this->score,
            'feedback' => $this->feedback,
            'evaluated_at' => $this->evaluated_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
