<?php

namespace App\Models;

use App\Enums\QuizMode;
use App\Enums\QuizScope;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A saved quiz definition, private to its owner. Each attempt draws new random questions from the scope.
 *
 * @property QuizScope $scope_type
 * @property QuizMode $mode
 * @property array{difficulty_min?: int, difficulty_max?: int, types?: list<string>}|null $config
 */
#[Fillable(['title', 'scope_type', 'scope_id', 'mode', 'question_count', 'time_limit_seconds', 'config'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type' => QuizScope::class,
            'mode' => QuizMode::class,
            'scope_id' => 'integer',
            'question_count' => 'integer',
            'time_limit_seconds' => 'integer',
            'config' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<QuizAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
