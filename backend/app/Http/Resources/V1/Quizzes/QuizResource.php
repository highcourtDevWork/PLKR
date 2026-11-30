<?php

namespace App\Http\Resources\V1\Quizzes;

use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Quiz
 */
class QuizResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'scope' => [
                'type' => $this->scope_type,
                'id' => $this->scope_id,
                'title' => $this->whenHas('scope_title'),
            ],
            'mode' => $this->mode,
            'question_count' => $this->question_count,
            'time_limit_seconds' => $this->time_limit_seconds,
            'difficulty_min' => $this->config['difficulty_min'] ?? null,
            'difficulty_max' => $this->config['difficulty_max'] ?? null,
            'types' => $this->config['types'] ?? null,
            'attempts_count' => $this->whenCounted('attempts'),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
