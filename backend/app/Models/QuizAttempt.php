<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One run of a quiz. The question set and order are frozen in user_answers when it starts.
 * Every column is set by QuizAttemptService, so nothing is mass-assignable.
 *
 * @property QuizScope $scope_type
 * @property QuizMode $mode
 * @property AttemptStatus $status
 * @property Carbon $started_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $submitted_at
 * @property string|null $score
 * @property string|null $max_score
 */
class QuizAttempt extends Model
{
    /** Answers sent this many seconds after expires_at are still accepted, to absorb network latency. */
    public const GRACE_SECONDS = 5;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timed_out' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type' => QuizScope::class,
            'mode' => QuizMode::class,
            'status' => AttemptStatus::class,
            'scope_id' => 'integer',
            'timed_out' => 'boolean',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'question_count' => 'integer',
            'correct_count' => 'integer',
            'score' => 'decimal:2',
            'max_score' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /** @return HasMany<UserAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(UserAnswer::class)->orderBy('position');
    }

    public function isInProgress(): bool
    {
        return $this->status === AttemptStatus::InProgress;
    }

    /** Past the time limit (plus the grace period) while still in progress. */
    public function hasExpired(): bool
    {
        return $this->isInProgress()
            && $this->expires_at !== null
            && now()->greaterThan($this->expires_at->copy()->addSeconds(self::GRACE_SECONDS));
    }
}
