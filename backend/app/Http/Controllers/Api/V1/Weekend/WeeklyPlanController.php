<?php

namespace App\Http\Controllers\Api\V1\Weekend;

use App\Enums\QuizMode;
use App\Enums\QuizScope;
use App\Enums\WeeklyPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Weekend\StoreWeeklyPlanRequest;
use App\Http\Resources\V1\Weekend\WeeklyPlanResource;
use App\Models\LearningPath;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Quizzes\QuizAttemptService;
use App\Services\Weekend\WeekCalendar;
use App\Services\Weekend\WeeklyCoach;
use App\Services\Weekend\WeeklyPlanner;
use App\Services\Weekend\WeeklyReportBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Weekend Sprint: weekly plans, the weekly assessment, the end-of-week report and the AI coach. */
class WeeklyPlanController extends Controller
{
    public const ASSESSMENT_QUESTIONS = 20;

    public const ASSESSMENT_SECONDS = 1800;

    public function __construct(private WeeklyPlanner $planner) {}

    /** History, newest week first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $plans = $request->user()->weeklyPlans()
            ->with('assessmentAttempt')
            ->withCount('planTopics')
            ->orderByDesc('week_start')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();
        $this->attachPaths($plans->getCollection());

        return WeeklyPlanResource::collection($plans);
    }

    /** This week's plan (null when not planned yet) and the week's study days. */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();
        $calendar = WeekCalendar::current($user);
        $plan = $user->weeklyPlans()->whereDate('week_start', $calendar->weekStart())->first();

        return response()->json([
            'data' => $plan ? $this->detail($plan, $user)->resolve($request) : null,
            'meta' => [...$calendar->toArray(), 'study_minutes_per_day' => $user->study_minutes_per_day],
        ]);
    }

    public function store(StoreWeeklyPlanRequest $request): JsonResponse
    {
        $plan = $this->planner->create($request->user(), $request->pathIds());

        return $this->detail($plan, $request->user())->response()->setStatusCode(201);
    }

    public function show(Request $request, WeeklyPlan $plan): WeeklyPlanResource
    {
        Gate::authorize('view', $plan);

        return $this->detail($plan, $request->user());
    }

    /** Discard a plan to plan the week again. A finished week stays in the history. */
    public function destroy(WeeklyPlan $plan): Response
    {
        Gate::authorize('delete', $plan);
        if ($plan->isCompleted()) {
            throw new ConflictHttpException('A finished week cannot be deleted.');
        }
        $plan->delete();

        return response()->noContent();
    }

    /**
     * Start the weekly assessment (timed, from the plan's topics), or return the one still running.
     * 201 with the new attempt id, 200 when it was already in progress.
     */
    public function assessment(Request $request, WeeklyPlan $plan, QuizAttemptService $attempts): JsonResponse
    {
        Gate::authorize('update', $plan);
        if ($plan->isCompleted()) {
            throw new ConflictHttpException('This week is finished.');
        }

        $running = $plan->assessmentAttempt;
        if ($running && $running->isInProgress() && ! $attempts->expireIfDue($running)) {
            return response()->json(['data' => ['attempt_id' => $running->id]]);
        }

        $attempt = $attempts->start($request->user(), [
            'title' => 'Weekly assessment · week of '.$plan->week_start->format('j M Y'),
            'scope_type' => QuizScope::WeeklyPlan->value,
            'scope_id' => $plan->id,
            'mode' => QuizMode::Assessment->value,
            'question_count' => self::ASSESSMENT_QUESTIONS,
            'time_limit_seconds' => self::ASSESSMENT_SECONDS,
        ]);
        $plan->assessment_attempt_id = $attempt->id;
        $plan->save();

        return response()->json(['data' => ['attempt_id' => $attempt->id]], 201);
    }

    /** Finish the week: writes the report. 409 while the assessment is still running. */
    public function complete(Request $request, WeeklyPlan $plan, WeeklyReportBuilder $reports, QuizAttemptService $attempts): WeeklyPlanResource
    {
        Gate::authorize('update', $plan);
        if ($plan->isCompleted()) {
            throw new ConflictHttpException('This week is already finished.');
        }
        $running = $plan->assessmentAttempt;
        if ($running && $running->isInProgress() && ! $attempts->expireIfDue($running)) {
            throw new ConflictHttpException('Submit the weekly assessment first.');
        }
        $plan->unsetRelation('assessmentAttempt');

        $user = $request->user();
        DB::transaction(function () use ($plan, $user, $reports) {
            $plan->report = $reports->build($plan, $user);
            $plan->status = WeeklyPlanStatus::Completed;
            $plan->completed_at = now();
            $plan->save();
        });

        return $this->detail($plan, $user);
    }

    /** AI coaching summary of a finished week (rate-limited, 503 without a key, 429 over the budget). */
    public function coach(Request $request, WeeklyPlan $plan, WeeklyCoach $coach): WeeklyPlanResource
    {
        Gate::authorize('update', $plan);
        $coach->run($request->user(), $plan);

        return $this->detail($plan, $request->user());
    }

    private function detail(WeeklyPlan $plan, User $user): WeeklyPlanResource
    {
        $this->planner->withDetails($plan, $user);
        $this->attachPaths(collect([$plan]));

        return new WeeklyPlanResource($plan);
    }

    /**
     * Sets `learning_paths` ({id, title} of the focus paths, deleted ones included) on each plan, in one query.
     *
     * @param  Collection<int, WeeklyPlan>  $plans
     */
    private function attachPaths(Collection $plans): void
    {
        $ids = $plans->flatMap(fn (WeeklyPlan $p) => $p->learning_path_ids)->unique()->values();
        $titles = LearningPath::withTrashed()->whereIn('id', $ids)->pluck('title', 'id');

        $plans->each(fn (WeeklyPlan $p) => $p->setAttribute('learning_paths', collect($p->learning_path_ids)
            ->filter(fn (int $id) => $titles->has($id))
            ->map(fn (int $id) => ['id' => $id, 'title' => $titles[$id]])
            ->values()
            ->all()));
    }
}
