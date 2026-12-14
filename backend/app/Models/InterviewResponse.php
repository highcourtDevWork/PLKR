<?php

namespace App\Models;

use App\Enums\InterviewTurnKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One interviewer prompt (a question or a follow-up) and the user's answer to it, with its evaluation.
 * Set by InterviewConductor only, so nothing is mass-assignable.
 *
 * @property InterviewTurnKind $kind
 * @property array{feedback: string, strengths: list<string>, gaps: list<string>}|null $evaluation
 * @property Carbon|null $answered_at
 * @property Carbon|null $evaluated_at
 */
class InterviewResponse extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InterviewTurnKind::class,
            'is_coding' => 'boolean',
            'evaluation' => 'array',
            'score' => 'integer',
            'answered_at' => 'datetime',
            'evaluated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InterviewSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(InterviewSession::class, 'interview_session_id');
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class)->withTrashed();
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }
}
