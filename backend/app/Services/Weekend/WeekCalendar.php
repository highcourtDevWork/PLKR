<?php

namespace App\Services\Weekend;

use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A user's local week (Monday to Sunday, in users.timezone) and their study days in it.
 * With two or more study days, the last one is the practice day and the others are learning days;
 * with one, it is both.
 */
final class WeekCalendar
{
    /**
     * @param  list<int>  $weekdays  ISO weekdays, sorted
     */
    private function __construct(
        public readonly CarbonImmutable $start,
        public readonly array $weekdays,
    ) {}

    public static function current(User $user, ?CarbonInterface $at = null): self
    {
        $local = CarbonImmutable::instance($at ?? now())->setTimezone($user->timezone);

        return new self($local->startOfWeek(CarbonInterface::MONDAY), $user->studyWeekdays());
    }

    public static function forPlan(WeeklyPlan $plan, User $user): self
    {
        return new self(CarbonImmutable::parse($plan->week_start->toDateString(), $user->timezone), $user->studyWeekdays());
    }

    public function weekStart(): string
    {
        return $this->start->toDateString();
    }

    /** The first instant of the week, in UTC. */
    public function startUtc(): CarbonImmutable
    {
        return $this->start->utc();
    }

    /** The first instant after the week, in UTC. */
    public function endUtc(): CarbonImmutable
    {
        return $this->start->addWeek()->utc();
    }

    /** @return list<int> */
    public function learnWeekdays(): array
    {
        return count($this->weekdays) > 1 ? array_slice($this->weekdays, 0, -1) : $this->weekdays;
    }

    public function practiceWeekday(): int
    {
        return $this->weekdays[count($this->weekdays) - 1];
    }

    /**
     * @return array{week_start: string, week_end: string, learn_days: list<array{date: string, weekday: string}>, practice_day: array{date: string, weekday: string}}
     */
    public function toArray(): array
    {
        return [
            'week_start' => $this->weekStart(),
            'week_end' => $this->start->addDays(6)->toDateString(),
            'learn_days' => array_map(fn (int $d) => $this->day($d), $this->learnWeekdays()),
            'practice_day' => $this->day($this->practiceWeekday()),
        ];
    }

    /** @return array{date: string, weekday: string} */
    private function day(int $isoWeekday): array
    {
        $date = $this->start->addDays($isoWeekday - 1);

        return ['date' => $date->toDateString(), 'weekday' => strtolower($date->englishDayOfWeek)];
    }
}
