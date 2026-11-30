<?php

namespace App\Http\Resources\V1\Quizzes;

use App\Models\QuizAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Attempt summary (history list). The detail with questions is QuizAttemptDetailResource.
 *
 * @mixin QuizAttempt
 */
class QuizAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $max = $this->max_score !== null ? (float) $this->max_score : null;

        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'title' => $this->title,
            'scope' => [
                'type' => $this->scope_type,
                'id' => $this->scope_id,
                'title' => $this->whenHas('scope_title'),
            ],
            'mode' => $this->mode,
            'status' => $this->status,
            'timed_out' => $this->timed_out,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'question_count' => $this->question_count,
            'correct_count' => $this->correct_count,
            'score' => $this->score !== null ? (float) $this->score : null,
            'max_score' => $max,
            'percentage' => $max ? round((float) $this->score / $max * 100, 1) : null,
        ];
    }
}
