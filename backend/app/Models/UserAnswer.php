<?php

namespace App\Models;

use App\Enums\GradedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A user's answer to one question of an attempt. Created (empty) when the attempt starts.
 * Every column is set by QuizAttemptService, so nothing is mass-assignable.
 *
 * @property list<int>|null $selected_option_ids
 * @property GradedBy|null $graded_by
 * @property Carbon|null $answered_at
 * @property string|null $score
 * @property string|null $ai_feedback Markdown from AI grading; kept when the user overrides with a self-grade
 */
class UserAnswer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'selected_option_ids' => 'array',
            'is_correct' => 'boolean',
            'score' => 'decimal:4',
            'graded_by' => GradedBy::class,
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<QuizAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }

    /**
     * Soft-deleted questions are still shown in attempts that used them.
     *
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }
}
