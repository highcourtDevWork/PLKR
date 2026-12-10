<?php

namespace App\Models;

use App\Enums\WeeklyPlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A user's plan for one local week (Monday to Sunday). Every column is set by WeeklyPlanner and
 * WeeklyReportBuilder, so nothing is mass-assignable.
 *
 * @property Carbon $week_start
 * @property list<int> $learning_path_ids
 * @property WeeklyPlanStatus $status
 * @property array<string, mixed>|null $report
 * @property Carbon|null $completed_at
 */
class WeeklyPlan extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'learning_path_ids' => 'array',
            'status' => WeeklyPlanStatus::class,
            'report' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WeeklyPlanTopic, $this> */
    public function planTopics(): HasMany
    {
        return $this->hasMany(WeeklyPlanTopic::class)->orderBy('position');
    }

    /** @return BelongsTo<QuizAttempt, $this> */
    public function assessmentAttempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'assessment_attempt_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === WeeklyPlanStatus::Completed;
    }
}
