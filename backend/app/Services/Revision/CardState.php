<?php

namespace App\Services\Revision;

use App\Enums\ScheduleState;
use Carbon\CarbonImmutable;

/**
 * The memory state of one item, as the scheduler sees it (no Eloquent).
 * fuzzSeed makes the interval fuzz deterministic, so the projected intervals shown before a review
 * are exactly what the review then schedules.
 */
final readonly class CardState
{
    public function __construct(
        public ScheduleState $state = ScheduleState::New,
        public int $step = 0,
        public ?float $stability = null,
        public ?float $difficulty = null,
        public ?CarbonImmutable $lastReviewedAt = null,
        public int $reps = 0,
        public int $lapses = 0,
        public string $fuzzSeed = '',
    ) {}
}
