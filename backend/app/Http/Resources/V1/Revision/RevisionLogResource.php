<?php

namespace App\Http\Resources\V1\Revision;

use App\Models\RevisionLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One review in the history. Load `schedule.flashcard`, `schedule.question` (both include trashed items).
 *
 * @mixin RevisionLog
 */
class RevisionLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $schedule = $this->schedule;
        $card = $schedule->isFlashcard();

        return [
            'id' => $this->id,
            'schedule_id' => $this->revision_schedule_id,
            'item_type' => $card ? 'flashcard' : 'question',
            'item' => [
                'id' => $card ? $schedule->flashcard_id : $schedule->question_id,
                'text' => Str::limit($card ? $schedule->flashcard->front : $schedule->question->stem, 200),
                'is_deleted' => ($card ? $schedule->flashcard : $schedule->question)->trashed(),
            ],
            'topic_id' => $schedule->topic_id,
            'rating' => $this->rating->value,
            'source' => $this->source,
            'state_before' => $this->state_before->label(),
            'stability_before' => $this->stability_before,
            'stability_after' => $this->stability_after,
            'difficulty_before' => $this->difficulty_before,
            'difficulty_after' => $this->difficulty_after,
            'retrievability' => $this->retrievability,
            'elapsed_days' => $this->elapsed_days,
            'scheduled_days' => $this->scheduled_days,
            'duration_ms' => $this->duration_ms,
            'reviewed_at' => $this->reviewed_at->toIso8601ZuluString(),
        ];
    }
}
