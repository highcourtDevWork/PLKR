<?php

namespace App\Services\Revision;

use App\Enums\Rating;
use App\Enums\ScheduleState;
use Carbon\CarbonImmutable;

/** The outcome of rating an item: its new memory state, when it is due again, and log values. */
final readonly class SchedulingResult
{
    public function __construct(
        public Rating $rating,
        public ScheduleState $state,
        public int $step,
        public float $stability,
        public float $difficulty,
        public CarbonImmutable $dueAt,
        public int $intervalSeconds,
        public float $scheduledDays,
        public float $elapsedDays,
        public ?float $retrievability,
        public int $reps,
        public int $lapses,
    ) {}
}
