<?php

namespace App\Models;

use App\Enums\PlanDay;
use App\Enums\PlanReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A topic in a weekly plan. Whether it is done comes from the user's topic progress.
 *
 * @property PlanDay $day
 * @property PlanReason $reason
 */
class WeeklyPlanTopic extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day' => PlanDay::class,
            'reason' => PlanReason::class,
        ];
    }

    /** @return BelongsTo<WeeklyPlan, $this> */
    public function weeklyPlan(): BelongsTo
    {
        return $this->belongsTo(WeeklyPlan::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
