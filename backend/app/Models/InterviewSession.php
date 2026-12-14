<?php

namespace App\Models;

use App\Enums\InterviewStatus;
use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use Database\Factories\InterviewSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One mock interview. Every column is set by InterviewConductor and InterviewReportBuilder.
 *
 * @property InterviewTrack $track
 * @property Seniority $seniority
 * @property array{question_count: int, follow_up_depth: int, duration_minutes: int, include_coding: bool, learning_path_ids: list<int>, topic_ids: list<int>, question_ids: list<int>} $settings the topic and question ids the interviewer draws on are chosen at the start
 * @property InterviewStatus $status
 * @property Carbon $started_at
 * @property Carbon $expires_at
 * @property Carbon|null $ended_at
 * @property string|null $overall_score
 * @property array<string, mixed>|null $report
 */
class InterviewSession extends Model
{
    /** @use HasFactory<InterviewSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'track' => InterviewTrack::class,
            'seniority' => Seniority::class,
            'settings' => 'array',
            'status' => InterviewStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
            'report' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InterviewProfile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(InterviewProfile::class, 'interview_profile_id')->withTrashed();
    }

    /** @return HasMany<InterviewResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(InterviewResponse::class)->orderBy('position');
    }

    public function isInProgress(): bool
    {
        return $this->status === InterviewStatus::InProgress;
    }
}
