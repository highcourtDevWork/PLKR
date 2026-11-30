<?php

namespace App\Models;

use App\Enums\ContentSource;
use Database\Factories\FlashcardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A flashcard. Content only: per-user progress lives in revision_schedules.
 * user_id = null marks read-only system cards. topic_id and note_id are optional.
 *
 * @property ContentSource $source
 */
#[Fillable(['topic_id', 'front', 'back', 'hint'])]
class Flashcard extends Model
{
    /** @use HasFactory<FlashcardFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Mirrors the column defaults so a freshly created card has them in memory (strict mode).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'manual',
        'hint' => null,
        'note_id' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ContentSource::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /**
     * Schedules of every user. Always constrain to one user when loading.
     *
     * @return HasMany<RevisionSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(RevisionSchedule::class);
    }

    /**
     * Own cards plus system cards, unfiled or on topics that still exist.
     *
     * @param  Builder<Flashcard>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('flashcards.user_id', $user->id)->orWhereNull('flashcards.user_id'))
            ->where(fn (Builder $q) => $q->whereNull('flashcards.topic_id')->orWhereHas('topic'));
    }

    public function isSystem(): bool
    {
        return $this->user_id === null;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
