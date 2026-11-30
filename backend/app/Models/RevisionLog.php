<?php

namespace App\Models;

use App\Enums\Rating;
use App\Enums\ReviewSource;
use App\Enums\ScheduleState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One review, append-only (reviewed_at only, no created_at/updated_at). Written by ReviewService.
 *
 * @property Rating $rating
 * @property ReviewSource $source
 * @property ScheduleState $state_before
 * @property float|null $stability_before
 * @property float $stability_after
 * @property float|null $difficulty_before
 * @property float $difficulty_after
 * @property float|null $retrievability
 * @property float $elapsed_days
 * @property float $scheduled_days
 * @property CarbonInterface $reviewed_at
 */
class RevisionLog extends Model
{
    public $timestamps = false;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'review',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => Rating::class,
            'source' => ReviewSource::class,
            'state_before' => ScheduleState::class,
            'stability_before' => 'float',
            'stability_after' => 'float',
            'difficulty_before' => 'float',
            'difficulty_after' => 'float',
            'retrievability' => 'float',
            'elapsed_days' => 'float',
            'scheduled_days' => 'float',
            'duration_ms' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RevisionSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RevisionSchedule::class, 'revision_schedule_id');
    }
}
