<?php

namespace App\Models;

use App\Enums\ContentSource;
use App\Enums\QuestionCategory;
use App\Enums\QuestionStatus;
use App\Enums\QuestionType;
use App\Models\Concerns\FullTextSearch;
use App\Models\Concerns\HasTags;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A question in the bank. user_id = null marks the read-only system bank.
 *
 * @property QuestionType $type
 * @property QuestionCategory $category
 * @property QuestionStatus $status
 * @property ContentSource $source
 * @property list<array{title: string, url: string}>|null $references
 */
#[Fillable([
    'topic_id', 'type', 'category', 'difficulty', 'stem', 'expected_answer', 'explanation',
    'references', 'code_language', 'starter_code', 'status',
])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use FullTextSearch, HasFactory, HasTags, SoftDeletes;

    /**
     * Mirrors the column defaults so a freshly created question has them in memory (strict mode).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'approved',
        'source' => 'manual',
        'ai_generation_id' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'category' => QuestionCategory::class,
            'status' => QuestionStatus::class,
            'source' => ContentSource::class,
            'difficulty' => 'integer',
            'references' => 'array',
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

    /** @return HasMany<QuestionOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    /**
     * Own questions plus the system bank, on topics that still exist.
     *
     * @param  Builder<Question>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('questions.user_id', $user->id)->orWhereNull('questions.user_id'))
            ->whereHas('topic');
    }

    public function isSystem(): bool
    {
        return $this->user_id === null;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    protected static function fullTextColumns(): array
    {
        return ['stem'];
    }

    protected static function fullTextFallbackColumn(): string
    {
        return 'stem';
    }
}
