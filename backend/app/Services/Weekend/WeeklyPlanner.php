<?php

namespace App\Services\Weekend;

use App\Enums\PlanDay;
use App\Enums\PlanReason;
use App\Enums\QuestionStatus;
use App\Enums\TopicStatus;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicProgress;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTopic;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Builds the plan for the user's current week from their focus paths:
 * learning days get these paths' unfinished topics of last week, then the next topics of each path (in-progress first,
 * paths interleaved) up to the study time; the practice day gets the weakest recently practised topics.
 * Plans hold top-level topics; their subtopics are studied with them.
 */
class WeeklyPlanner
{
    public const DEFAULT_TOPIC_MINUTES = 30;

    public const MAX_WEAK_TOPICS = 3;

    public const WEAK_LOOKBACK_DAYS = 28;

    public function __construct(private WeakTopics $weakTopics) {}

    /**
     * @param  list<int>  $pathIds  focus paths, already validated as visible to the user
     */
    public function create(User $user, array $pathIds): WeeklyPlan
    {
        $calendar = WeekCalendar::current($user);
        if ($user->weeklyPlans()->whereDate('week_start', $calendar->weekStart())->exists()) {
            throw new ConflictHttpException('This week already has a plan.');
        }

        $completed = UserTopicProgress::where('user_id', $user->id)
            ->where('status', TopicStatus::Completed)
            ->pluck('topic_id')
            ->flip();

        $learn = [];
        $minutes = 0;
        $budget = $this->learnBudget($user, $calendar);
        $add = function (Topic $topic, PlanReason $reason) use (&$learn, &$minutes, $budget): bool {
            $cost = $topic->estimated_minutes ?? self::DEFAULT_TOPIC_MINUTES;
            if ($learn !== [] && $minutes + $cost > $budget) {
                return false;
            }
            $learn[$topic->id] = $reason;
            $minutes += $cost;

            return true;
        };

        foreach ($this->carryOver($user, $calendar, $pathIds) as $topic) {
            if (! $completed->has($topic->id)) {
                $add($topic, PlanReason::CarryOver);
            }
        }

        $progress = UserTopicProgress::where('user_id', $user->id)
            ->where('status', TopicStatus::InProgress)
            ->pluck('topic_id')
            ->flip();
        foreach ($this->interleave($this->candidates($pathIds, $completed, $progress)) as $topic) {
            if (isset($learn[$topic->id])) {
                continue;
            }
            if (! $add($topic, $progress->has($topic->id) ? PlanReason::Continue : PlanReason::New)) {
                break;
            }
        }

        $weak = $this->weakTopics->find($user, now()->subDays(self::WEAK_LOOKBACK_DAYS), self::MAX_WEAK_TOPICS, array_keys($learn));

        if ($learn === [] && $weak === []) {
            throw ValidationException::withMessages([
                'learning_path_ids' => 'Every topic in these paths is completed. Choose other paths.',
            ]);
        }

        try {
            return DB::transaction(function () use ($user, $calendar, $pathIds, $learn, $weak) {
                $plan = new WeeklyPlan;
                $plan->user_id = $user->id;
                $plan->week_start = Carbon::parse($calendar->weekStart());
                $plan->learning_path_ids = $pathIds;
                $plan->save();

                $rows = [];
                foreach ($learn as $topicId => $reason) {
                    $rows[] = ['topic_id' => $topicId, 'day' => PlanDay::Learn->value, 'reason' => $reason->value];
                }
                foreach ($weak as $w) {
                    $rows[] = ['topic_id' => $w['topic_id'], 'day' => PlanDay::Practice->value, 'reason' => PlanReason::Weak->value];
                }
                WeeklyPlanTopic::insert(array_map(
                    fn (array $row, int $i) => [...$row, 'weekly_plan_id' => $plan->id, 'position' => $i],
                    $rows,
                    array_keys($rows),
                ));

                return $plan;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('This week already has a plan.'); // a concurrent request won
        }
    }

    /**
     * Eager-loads what the plan page shows and sets, on each plan topic, `progress_status` (the user's
     * status on the topic) and `question_count` (approved questions on it and its subtopics, for the assessment).
     */
    public function withDetails(WeeklyPlan $plan, User $user): WeeklyPlan
    {
        $plan->load([
            'planTopics.topic' => fn ($q) => $q->withTrashed()->with(['module' => fn ($m) => $m->withTrashed()->with(['learningPath' => fn ($p) => $p->withTrashed()])]),
            'assessmentAttempt',
        ]);

        $topicIds = $plan->planTopics->pluck('topic_id');
        $status = UserTopicProgress::where('user_id', $user->id)
            ->whereIn('topic_id', $topicIds)
            ->pluck('status', 'topic_id');
        $parentOf = $this->withSubtopics($topicIds);
        $questions = Question::visibleTo($user)
            ->whereIn('topic_id', $parentOf->keys())
            ->where('status', QuestionStatus::Approved)
            ->groupBy('topic_id')
            ->selectRaw('topic_id, COUNT(*) AS n')
            ->pluck('n', 'topic_id');

        $counts = [];
        foreach ($questions as $topicId => $n) {
            $parent = $parentOf[$topicId];
            $counts[$parent] = ($counts[$parent] ?? 0) + (int) $n;
        }

        foreach ($plan->planTopics as $planTopic) {
            $planTopic->setAttribute('progress_status', $status[$planTopic->topic_id] ?? TopicStatus::NotStarted);
            $planTopic->setAttribute('question_count', $counts[$planTopic->topic_id] ?? 0);
        }

        return $plan;
    }

    /**
     * Live topics and their live subtopics, keyed by id, with the plan (top-level) topic id as the value.
     *
     * @param  Collection<int, int>  $topicIds
     * @return Collection<int, int>
     */
    public function withSubtopics(Collection $topicIds): Collection
    {
        if ($topicIds->isEmpty()) {
            return collect();
        }

        return Topic::whereIn('id', $topicIds)
            ->orWhereIn('parent_id', $topicIds)
            ->pluck('parent_id', 'id')
            ->map(fn (?int $parent, int $id) => $topicIds->contains($id) ? $id : (int) $parent);
    }

    /** Minutes for new material: every learning day, or 60% of the only study day (the rest is practice). */
    private function learnBudget(User $user, WeekCalendar $calendar): int
    {
        $days = count($calendar->learnWeekdays());

        return count($calendar->weekdays) > 1
            ? $user->study_minutes_per_day * $days
            : (int) round($user->study_minutes_per_day * 0.6);
    }

    /**
     * Learning topics of the most recent earlier plan that belong to the chosen paths, in plan order (live topics only).
     *
     * @param  list<int>  $pathIds
     * @return Collection<int, Topic>
     */
    private function carryOver(User $user, WeekCalendar $calendar, array $pathIds): Collection
    {
        $previous = $user->weeklyPlans()
            ->whereDate('week_start', '<', $calendar->weekStart())
            ->orderByDesc('week_start')
            ->first();
        if (! $previous) {
            return collect();
        }

        $ids = $previous->planTopics()->where('day', PlanDay::Learn)->pluck('topic_id');
        $topics = Topic::whereIn('id', $ids)
            ->whereHas('module', fn ($q) => $q->whereIn('learning_path_id', $pathIds))
            ->get()
            ->keyBy('id');

        return $ids->map(fn (int $id) => $topics->get($id))->filter()->values();
    }

    /**
     * Top-level topics of each path in reading order, not completed, in-progress ones first.
     *
     * @param  list<int>  $pathIds
     * @param  Collection<int, int>  $completed  topic id => index (flipped)
     * @param  Collection<int, int>  $inProgress  topic id => index (flipped)
     * @return list<list<Topic>> one list per path, in the order the paths were chosen
     */
    private function candidates(array $pathIds, Collection $completed, Collection $inProgress): array
    {
        $topics = Topic::query()
            ->select('topics.*', 'modules.learning_path_id')
            ->join('modules', 'modules.id', '=', 'topics.module_id')
            ->whereNull('modules.deleted_at')
            ->whereIn('modules.learning_path_id', $pathIds)
            ->whereNull('topics.parent_id')
            ->orderBy('modules.position')
            ->orderBy('modules.id')
            ->orderBy('topics.position')
            ->orderBy('topics.id')
            ->get()
            ->reject(fn (Topic $t) => $completed->has($t->id))
            ->groupBy('learning_path_id');

        return array_map(function (int $pathId) use ($topics, $inProgress) {
            [$started, $rest] = ($topics->get($pathId) ?? collect())->partition(fn (Topic $t) => $inProgress->has($t->id));

            return [...$started->values()->all(), ...$rest->values()->all()];
        }, $pathIds);
    }

    /**
     * Round-robin across the paths' lists.
     *
     * @param  list<list<Topic>>  $lists
     * @return \Generator<int, Topic>
     */
    private function interleave(array $lists): \Generator
    {
        $max = $lists === [] ? 0 : max(array_map('count', $lists));
        for ($i = 0; $i < $max; $i++) {
            foreach ($lists as $list) {
                if (isset($list[$i])) {
                    yield $list[$i];
                }
            }
        }
    }
}
