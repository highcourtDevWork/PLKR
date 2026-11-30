<?php

namespace App\Services\Revision;

use App\Enums\ScheduleState;
use App\Models\RevisionLog;
use App\Models\RevisionSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What to review now, within the user's daily limits. "Today" is the user's local day (users.timezone).
 *
 * - Learning/relearning items that are due always come first and don't count against a limit
 *   (they are time-sensitive continuations of today's work).
 * - Due review items: up to daily_review_limit minus the reviews of review-state items logged today.
 * - New items: up to daily_new_limit minus the new items introduced today (logs with state_before = new).
 * Due reviews and new items are interleaved round-robin across topics.
 *
 * Every query starts with user_id, is_suspended = 0, due_at <= now: the (user_id, is_suspended, due_at) index.
 */
class ReviewQueueService
{
    /**
     * @param  list<int>|null  $topicIds  restrict to these topics (null = all)
     * @return array{items: Collection<int, RevisionSchedule>, counts: array{due: int, new: int, total: int}, next_due_at: ?CarbonImmutable}
     */
    public function queue(User $user, int $limit, ?array $topicIds, CarbonImmutable $now): array
    {
        $counts = $this->counts($user, $topicIds, $now);

        $learning = $this->due($user, $topicIds, $now)
            ->whereIn('state', [ScheduleState::Learning, ScheduleState::Relearning])
            ->orderBy('due_at')->orderBy('id')
            ->limit($limit)->get();

        $reviews = $counts['review_allowed'] > 0
            ? $this->due($user, $topicIds, $now)->where('state', ScheduleState::Review)
                ->orderBy('due_at')->orderBy('id')
                ->limit(min($limit, $counts['review_allowed']))->get()
            : new Collection;

        $new = $counts['new'] > 0
            ? $this->due($user, $topicIds, $now)->where('state', ScheduleState::New)
                ->orderBy('due_at')->orderBy('id')
                ->limit(min($limit, $counts['new']))->get()
            : new Collection;

        $items = new Collection($learning->concat($this->interleave($reviews, $new))->take($limit)->values()->all());
        $items->load(['flashcard', 'question.options', 'topic:id,title']);

        $nextDueAt = RevisionSchedule::query()
            ->where('user_id', $user->id)->where('is_suspended', false)
            ->where('due_at', '>', $now)
            ->where('state', '!=', ScheduleState::New)
            ->when($topicIds !== null, fn (Builder $q) => $q->whereIn('topic_id', $topicIds))
            ->active()
            ->min('due_at');

        return [
            'items' => $items,
            'counts' => ['due' => $counts['due'], 'new' => $counts['new'], 'total' => $counts['due'] + $counts['new']],
            'next_due_at' => $nextDueAt ? CarbonImmutable::parse($nextDueAt, 'UTC') : null,
        ];
    }

    /**
     * Cheap counts for the sidebar badge: items due now (within the review limit) and new items available today.
     *
     * @return array{due_now: int, new_available: int}
     */
    public function summary(User $user, CarbonImmutable $now): array
    {
        $counts = $this->counts($user, null, $now);

        return ['due_now' => $counts['due'], 'new_available' => $counts['new']];
    }

    /**
     * Due counts per local day for the next $days days (index 0 = today, including overdue items).
     * New items are not forecast: they are introduced by the daily new limit, not by a due date.
     *
     * @return list<array{date: string, due: int}>
     */
    public function forecast(User $user, CarbonImmutable $now, int $days = 30): array
    {
        $todayStart = $now->setTimezone($user->timezone)->startOfDay();

        // Day boundaries in UTC (local midnights, so DST changes are handled), compared in one CASE expression.
        $cases = [];
        $bindings = [];
        for ($i = 1; $i <= $days; $i++) {
            $cases[] = 'WHEN due_at < ? THEN '.($i - 1);
            $bindings[] = $todayStart->addDays($i)->utc()->format('Y-m-d H:i:s');
        }

        $rows = RevisionSchedule::query()
            ->selectRaw('CASE '.implode(' ', $cases).' END AS day, COUNT(*) AS due', $bindings)
            ->where('user_id', $user->id)->where('is_suspended', false)
            ->where('due_at', '<', end($bindings))
            ->where('state', '!=', ScheduleState::New)
            ->active()
            ->groupBy('day')
            ->toBase()
            ->pluck('due', 'day');

        $forecast = [];
        for ($i = 0; $i < $days; $i++) {
            $forecast[] = ['date' => $todayStart->addDays($i)->toDateString(), 'due' => (int) ($rows[$i] ?? 0)];
        }

        return $forecast;
    }

    /**
     * Two queries: today's logs (one row) and due items grouped by state.
     *
     * @param  list<int>|null  $topicIds
     * @return array{due: int, new: int, review_allowed: int}
     */
    private function counts(User $user, ?array $topicIds, CarbonImmutable $now): array
    {
        $dayStart = $now->setTimezone($user->timezone)->startOfDay()->utc();

        $today = RevisionLog::query()
            ->where('user_id', $user->id)
            ->where('reviewed_at', '>=', $dayStart->format('Y-m-d H:i:s'))
            ->selectRaw('COALESCE(SUM(state_before = ?), 0) AS new_done, COALESCE(SUM(state_before = ?), 0) AS reviews_done', [
                ScheduleState::New->value, ScheduleState::Review->value,
            ])
            ->toBase()
            ->first();

        $remainingNew = max(0, $user->daily_new_limit - (int) ($today->new_done ?? 0));
        $remainingReviews = max(0, $user->daily_review_limit - (int) ($today->reviews_done ?? 0));

        $byState = $this->due($user, $topicIds, $now)
            ->selectRaw('state, COUNT(*) AS aggregate')
            ->groupBy('state')
            ->toBase()
            ->pluck('aggregate', 'state');

        $learning = (int) ($byState[ScheduleState::Learning->value] ?? 0) + (int) ($byState[ScheduleState::Relearning->value] ?? 0);
        $reviewAllowed = min((int) ($byState[ScheduleState::Review->value] ?? 0), $remainingReviews);

        return [
            'due' => $learning + $reviewAllowed,
            'new' => min((int) ($byState[ScheduleState::New->value] ?? 0), $remainingNew),
            'review_allowed' => $reviewAllowed,
        ];
    }

    /**
     * @param  list<int>|null  $topicIds
     * @return Builder<RevisionSchedule>
     */
    private function due(User $user, ?array $topicIds, CarbonImmutable $now): Builder
    {
        return RevisionSchedule::query()
            ->where('user_id', $user->id)
            ->where('is_suspended', false)
            ->where('due_at', '<=', $now->utc()->format('Y-m-d H:i:s'))
            ->when($topicIds !== null, fn (Builder $q) => $q->whereIn('topic_id', $topicIds))
            ->active();
    }

    /**
     * Round-robin across topics, in the order topics first appear (the most overdue first).
     * Within a topic, due reviews come before new items.
     *
     * @param  Collection<int, RevisionSchedule>  $reviews
     * @param  Collection<int, RevisionSchedule>  $new
     * @return list<RevisionSchedule>
     */
    private function interleave(Collection $reviews, Collection $new): array
    {
        $groups = [];
        foreach ($reviews->concat($new) as $schedule) {
            $groups[(string) $schedule->topic_id][] = $schedule;
        }

        $result = [];
        while ($groups !== []) {
            foreach ($groups as $key => $group) {
                $result[] = array_shift($groups[$key]);
                if ($groups[$key] === []) {
                    unset($groups[$key]);
                }
            }
        }

        return $result;
    }
}
