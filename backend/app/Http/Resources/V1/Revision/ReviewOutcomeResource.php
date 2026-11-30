<?php

namespace App\Http\Resources\V1\Revision;

use App\Models\QuestionOption;
use App\Services\Revision\ReviewOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Response of POST /revision/reviews: the updated schedule (next due_at), the rating actually applied,
 * and for questions the answer reveal.
 *
 * @property ReviewOutcome $resource
 */
class ReviewOutcomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $outcome = $this->resource;
        $question = $outcome->question;

        return [
            'schedule' => (new ScheduleResource($outcome->schedule))->toArray($request),
            'rating' => $outcome->rating->value,
            'submitted_rating' => $outcome->submittedRating->value,
            'forced_again' => $outcome->forcedAgain(),
            'result' => $question ? [
                'is_correct' => $outcome->isCorrect,
                'correct_option_ids' => $question->options->where('is_correct', true)->pluck('id')->values(),
                'options' => $question->options->map(fn (QuestionOption $o) => [
                    'id' => $o->id,
                    'body' => $o->body,
                    'is_correct' => $o->is_correct,
                    'explanation' => $o->explanation,
                ])->values(),
                'expected_answer' => $question->expected_answer,
                'explanation' => $question->explanation,
                'references' => $question->references ?? [],
            ] : null,
        ];
    }
}
