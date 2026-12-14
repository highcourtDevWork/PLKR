<?php

namespace App\Models;

use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use Database\Factories\InterviewProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A saved mock-interview setup, optionally tied to a real interview date. Always user-owned.
 *
 * @property InterviewTrack $track
 * @property Seniority $seniority
 * @property Carbon|null $target_date
 * @property array{question_count: int, follow_up_depth: int, duration_minutes: int, include_coding: bool, learning_path_ids: list<int>} $settings
 */
#[Fillable(['name', 'track', 'seniority', 'target_date', 'settings'])]
class InterviewProfile extends Model
{
    /** @use HasFactory<InterviewProfileFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'track' => InterviewTrack::class,
            'seniority' => Seniority::class,
            'target_date' => 'date',
            'settings' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<InterviewSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(InterviewSession::class);
    }
}
