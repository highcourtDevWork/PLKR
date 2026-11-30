<?php

namespace App\Http\Resources\V1\Revision;

use App\Enums\ForgettingRisk;
use App\Models\RevisionSchedule;
use App\Services\Revision\FsrsScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One user's schedule for one item. `retrievability`, `forgetting_risk` and `risk` are computed for now
 * (null for new items). `item` (a short summary) and `topic` appear when loaded (schedule lists).
 *
 * @mixin RevisionSchedule
 */
class ScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $r = app(FsrsScheduler::class)->retrievability($this->cardState(), CarbonImmutable::now());
        $itemLoaded = $this->isFlashcard() ? $this->relationLoaded('flashcard') : $this->relationLoaded('question');

        return [
            'id' => $this->id,
            'item_type' => $this->isFlashcard() ? 'flashcard' : 'question',
            'flashcard_id' => $this->flashcard_id,
            'question_id' => $this->question_id,
            'topic_id' => $this->topic_id,
            'state' => $this->state->label(),
            'step' => $this->step,
            'stability' => $this->stability,
            'difficulty' => $this->difficulty,
            'due_at' => $this->due_at->toIso8601ZuluString(),
            'last_reviewed_at' => $this->last_reviewed_at?->toIso8601ZuluString(),
            'reps' => $this->reps,
            'lapses' => $this->lapses,
            'is_suspended' => $this->is_suspended,
            'retrievability' => $r === null ? null : round($r, 4),
            'forgetting_risk' => $r === null ? null : round(1 - $r, 4),
            'risk' => $r === null ? null : ForgettingRisk::fromRisk(1 - $r)->value,
            'item' => $this->when($itemLoaded, fn () => $this->isFlashcard()
                ? ['id' => $this->flashcard_id, 'text' => Str::limit($this->flashcard->front, 200), 'question_type' => null]
                : ['id' => $this->question_id, 'text' => Str::limit($this->question->stem, 200), 'question_type' => $this->question->type]),
            'topic' => $this->when($this->relationLoaded('topic'), fn () => $this->topic
                ? ['id' => $this->topic->id, 'title' => $this->topic->title]
                : null),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
