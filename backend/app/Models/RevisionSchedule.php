<?php

namespace App\Models;

use App\Enums\QuestionStatus;
use App\Enums\ScheduleState;
use App\Services\Revision\CardState;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\RevisionScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One user's memory state for one item: a flashcard or a question (exactly one, CHECK constraint).
 * topic_id is a denormalized copy of the item's topic. Written only by the revision services.
 *
 * @property ScheduleState $state
 * @property float|null $stability
 * @property float|null $difficulty
 * @property CarbonInterface $due_at
 * @property CarbonInterface|null $last_reviewed_at
 */
#[Fillable(['user_id', 'flashcard_id', 'question_id', 'topic_id', 'state', 'due_at'])]
class RevisionSchedule extends Model
{
    /** @use HasFactory<RevisionScheduleFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults so a freshly created schedule has them in memory (strict mode).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'flashcard_id' => null,
        'question_id' => null,
        'topic_id' => null,
        'state' => 0,
        'step' => 0,
        'stability' => null,
        'difficulty' => null,
        'last_reviewed_at' => null,
        'reps' => 0,
        'lapses' => 0,
        'is_suspended' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => ScheduleState::class,
            'step' => 'integer',
            'stability' => 'float',
            'difficulty' => 'float',
            'due_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
            'reps' => 'integer',
            'lapses' => 'integer',
            'is_suspended' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Includes trashed cards so the history can still show them; the queue filters them out with active().
     *
     * @return BelongsTo<Flashcard, $this>
     */
    public function flashcard(): BelongsTo
    {
        return $this->belongsTo(Flashcard::class)->withTrashed();
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return HasMany<RevisionLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(RevisionLog::class);
    }

    /**
     * Schedules whose item is still in use: the card or question isn't deleted, its topic (if any) isn't
     * deleted, and a question is approved. Schedules of deleted items simply drop out of every list.
     *
     * @param  Builder<RevisionSchedule>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereHas('flashcard', fn (Builder $f) => $f->withoutTrashed()
                ->where(fn (Builder $t) => $t->whereNull('flashcards.topic_id')->orWhereHas('topic')))
            ->orWhereHas('question', fn (Builder $qq) => $qq->withoutTrashed()
                ->where('questions.status', QuestionStatus::Approved)
                ->whereHas('topic')));
    }

    public function isFlashcard(): bool
    {
        return $this->flashcard_id !== null;
    }

    public function cardState(): CardState
    {
        return new CardState(
            state: $this->state,
            step: $this->step,
            stability: $this->stability,
            difficulty: $this->difficulty,
            lastReviewedAt: $this->last_reviewed_at ? CarbonImmutable::instance($this->last_reviewed_at) : null,
            reps: $this->reps,
            lapses: $this->lapses,
            fuzzSeed: $this->id.':'.$this->reps,
        );
    }
}
