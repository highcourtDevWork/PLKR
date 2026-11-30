<?php

namespace App\Http\Resources\V1\Revision;

use App\Models\Flashcard;
use App\Models\RevisionSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A flashcard. `schedule` is the current user's schedule (load `schedules` constrained to the user), or null
 * when the card isn't in their revision.
 *
 * @mixin Flashcard
 */
class FlashcardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'topic_id' => $this->topic_id,
            'topic' => $this->when($this->relationLoaded('topic'), fn () => $this->topic
                ? ['id' => $this->topic->id, 'title' => $this->topic->title]
                : null),
            'note_id' => $this->note_id,
            'front' => $this->front,
            'back' => $this->back,
            'hint' => $this->hint,
            'source' => $this->source,
            'is_system' => $this->isSystem(),
            'can_edit' => $this->isOwnedBy($request->user()),
            'schedule' => $this->when($this->relationLoaded('schedules'), function () {
                /** @var RevisionSchedule|null $schedule */
                $schedule = $this->schedules->first();

                return $schedule ? [
                    'id' => $schedule->id,
                    'state' => $schedule->state->label(),
                    'due_at' => $schedule->due_at->toIso8601ZuluString(),
                    'is_suspended' => $schedule->is_suspended,
                ] : null;
            }),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
