<?php

namespace App\Services\Revision;

use App\Enums\ContentSource;
use App\Models\Flashcard;
use App\Models\Note;
use App\Models\RevisionSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Writes flashcards. A new card is enrolled into the author's revision at once (state new, due now). */
class FlashcardService
{
    public function __construct(private ReviewService $reviews) {}

    /**
     * @param  array{topic_id?: int|null, front: string, back: string, hint?: string|null}  $data
     */
    public function create(User $user, array $data, ?Note $note = null, ContentSource $source = ContentSource::Manual): Flashcard
    {
        return DB::transaction(function () use ($user, $data, $note, $source) {
            $card = new Flashcard($data);
            $card->user_id = $user->id;
            $card->note_id = $note?->id;
            $card->source = $source;
            $card->save();

            $this->reviews->enroll($user, $card);

            return $card;
        });
    }

    /**
     * Cards made from a note: filed under the note's topic (if it still exists).
     *
     * @param  list<array{front: string, back: string, hint?: string|null}>  $cards
     * @return Collection<int, Flashcard>
     */
    public function createFromNote(User $user, Note $note, array $cards): Collection
    {
        $topicId = $note->topic_id !== null && $note->topic()->exists() ? $note->topic_id : null;

        return DB::transaction(fn () => new Collection(array_map(
            fn (array $card) => $this->create($user, [...$card, 'topic_id' => $topicId], $note),
            $cards,
        )));
    }

    /**
     * @param  array<string, mixed>  $data  validated, partial
     */
    public function update(Flashcard $card, array $data): Flashcard
    {
        return DB::transaction(function () use ($card, $data) {
            $card->fill($data);
            $topicChanged = $card->isDirty('topic_id');
            $card->save();

            if ($topicChanged) {
                // Keep the denormalized topic of the schedules in sync.
                RevisionSchedule::where('flashcard_id', $card->id)->update(['topic_id' => $card->topic_id]);
            }

            return $card;
        });
    }
}
