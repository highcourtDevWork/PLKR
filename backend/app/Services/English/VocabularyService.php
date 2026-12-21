<?php

namespace App\Services\English;

use App\Enums\ContentSource;
use App\Enums\VocabularyStatus;
use App\Models\Flashcard;
use App\Models\RevisionSchedule;
use App\Models\User;
use App\Models\UserVocabulary;
use App\Models\VocabularyWord;
use App\Services\Revision\FlashcardService;
use App\Services\Revision\ReviewService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Daily words, and the link between a word and its flashcard. */
class VocabularyService
{
    public const WORDS_PER_DAY = 5;

    public function __construct(
        private FlashcardService $flashcards,
        private ReviewService $reviews,
    ) {}

    /** The user's local day, in which daily words are counted. */
    public function today(User $user): string
    {
        return now()->setTimezone($user->timezone)->toDateString();
    }

    /**
     * Today's words. The first call of a local day introduces the next words the user has not met;
     * later calls return the same ones.
     *
     * @return Collection<int, VocabularyWord>
     */
    public function dailyWords(User $user): Collection
    {
        $today = $this->today($user);

        return $this->introducedOn($user, $today) ?? DB::transaction(function () use ($user, $today) {
            // Two parallel first requests must not introduce ten words.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($words = $this->introducedOn($user, $today)) {
                return $words;
            }

            VocabularyWord::whereDoesntHave('userWords', fn ($q) => $q->where('user_id', $user->id))
                ->orderBy('id')->limit(self::WORDS_PER_DAY)->pluck('id')
                ->each(fn (int $id) => $user->vocabulary()->create([
                    'vocabulary_word_id' => $id, 'status' => VocabularyStatus::New, 'introduced_on' => $today,
                ]));

            return $this->introducedOn($user, $today) ?? new Collection;
        });
    }

    /**
     * learning puts a flashcard of the word into revision (once; it is reused and resumed later).
     * known pauses that card.
     */
    public function setStatus(User $user, VocabularyWord $word, VocabularyStatus $status): void
    {
        DB::transaction(function () use ($user, $word, $status) {
            User::whereKey($user->id)->lockForUpdate()->first(); // a double click must not make two cards
            $entry = $user->vocabulary()->firstOrNew(['vocabulary_word_id' => $word->id]);
            $entry->status = $status;

            if ($status === VocabularyStatus::Learning) {
                $card = $entry->flashcard()->first() ?? $this->createCard($user, $word); // a deleted card is replaced
                $this->reviews->enroll($user, $card);
                $entry->flashcard_id = $card->id;
            }
            $entry->save();

            if ($entry->flashcard_id !== null) {
                RevisionSchedule::where('user_id', $user->id)->where('flashcard_id', $entry->flashcard_id)
                    ->update(['is_suspended' => $status === VocabularyStatus::Known]);
            }
        });
    }

    private function createCard(User $user, VocabularyWord $word): Flashcard
    {
        return $this->flashcards->create($user, [
            'front' => "What does **{$word->word}** ({$word->part_of_speech}) mean?",
            'back' => "{$word->definition}\n\n*{$word->example}*",
            'hint' => $word->ipa,
        ], source: ContentSource::Seed);
    }

    /**
     * @return Collection<int, VocabularyWord>|null null when no words were introduced on that day
     */
    private function introducedOn(User $user, string $day): ?Collection
    {
        $words = VocabularyWord::whereHas('userWords', fn ($q) => $q->where('user_id', $user->id)->where('introduced_on', $day))
            ->with(['progress' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderBy('id')->get();

        return $words->isEmpty() ? null : $words;
    }

    /** Words the user has not met yet. */
    public function remaining(User $user): int
    {
        return VocabularyWord::count() - UserVocabulary::where('user_id', $user->id)->count();
    }
}
