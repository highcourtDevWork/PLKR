<?php

namespace App\Http\Resources\V1\English;

use App\Models\PracticePrompt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PracticePrompt
 */
class PracticePromptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'level' => $this->level,
            'body' => $this->body,
            'submissions_count' => $this->whenCounted('submissions'),
        ];
    }
}
