<?php

namespace App\Http\Resources\V1\Revision;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\RevisionSchedule;
use App\Services\Revision\FsrsScheduler;
use App\Services\Revision\SchedulingResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item of the review queue: the schedule, the content to show, and the projected outcome of each rating.
 * Load `flashcard`, `question.options` and `topic` first.
 *
 * Choice questions carry no correctness (no is_correct, correct ids, explanations); those come back in the
 * review response. Open questions include the expected answer, because the user rates against it.
 *
 * @mixin RevisionSchedule
 */
class QueueItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $projections = app(FsrsScheduler::class)->preview($this->cardState(), CarbonImmutable::now(), $request->user()->desired_retention);

        return [
            'schedule' => (new ScheduleResource($this->resource))->toArray($request),
            'topic' => $this->topic ? ['id' => $this->topic->id, 'title' => $this->topic->title] : null,
            'flashcard' => $this->isFlashcard() ? [
                'id' => $this->flashcard->id,
                'front' => $this->flashcard->front,
                'back' => $this->flashcard->back,
                'hint' => $this->flashcard->hint,
                'note_id' => $this->flashcard->note_id,
            ] : null,
            'question' => $this->isFlashcard() ? null : self::question($this->question),
            'projections' => array_values(array_map(fn (SchedulingResult $p) => self::projection($p), $projections)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function projection(SchedulingResult $p): array
    {
        return [
            'rating' => $p->rating->value,
            'state' => $p->state->label(),
            'interval_seconds' => $p->intervalSeconds,
            'due_at' => $p->dueAt->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function question(Question $question): array
    {
        $open = ! $question->type->hasOptions();

        return [
            'id' => $question->id,
            'type' => $question->type,
            'category' => $question->category,
            'difficulty' => $question->difficulty,
            'stem' => $question->stem,
            'code_language' => $question->code_language,
            'starter_code' => $question->starter_code,
            'options' => $question->options->map(fn (QuestionOption $o) => ['id' => $o->id, 'body' => $o->body])->values(),
            // Open questions are self-rated against the model answer, so it is part of the card's back.
            'expected_answer' => $open ? $question->expected_answer : null,
            'explanation' => $open ? $question->explanation : null,
        ];
    }
}
