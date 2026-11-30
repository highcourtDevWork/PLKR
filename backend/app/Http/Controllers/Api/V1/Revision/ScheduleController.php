<?php

namespace App\Http\Controllers\Api\V1\Revision;

use App\Enums\ForgettingRisk;
use App\Enums\ScheduleState;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Revision\UpdateScheduleRequest;
use App\Http\Resources\V1\Revision\ScheduleResource;
use App\Models\RevisionSchedule;
use App\Services\Revision\FsrsScheduler;
use App\Services\Revision\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Browsing and managing the user's scheduled items. Schedules of deleted items are hidden. */
class ScheduleController extends Controller
{
    public function __construct(
        private ReviewService $reviews,
        private FsrsScheduler $scheduler,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $base = RevisionSchedule::where('user_id', $request->user()->id)
            ->active()
            ->with(['flashcard', 'question', 'topic:id,title']);

        $schedules = QueryBuilder::for($base)
            ->allowedFilters(
                AllowedFilter::callback('state', fn (Builder $q, mixed $value) => $q->whereIn('state', $this->states($value))),
                AllowedFilter::callback('risk', fn (Builder $q, mixed $value) => $this->filterRisk($q, $value)),
                AllowedFilter::exact('topic_id'),
                AllowedFilter::callback('type', fn (Builder $q, mixed $value) => match ($value) {
                    'flashcard' => $q->whereNotNull('flashcard_id'),
                    'question' => $q->whereNotNull('question_id'),
                    default => throw ValidationException::withMessages(['filter.type' => 'The type must be flashcard or question.']),
                }),
                AllowedFilter::callback('is_suspended', fn (Builder $q, mixed $value) => $q->where('is_suspended', filter_var($value, FILTER_VALIDATE_BOOLEAN))),
            )
            ->allowedSorts('due_at', 'last_reviewed_at')
            ->defaultSort('due_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return ScheduleResource::collection($schedules);
    }

    public function update(UpdateScheduleRequest $request, RevisionSchedule $schedule): ScheduleResource
    {
        return new ScheduleResource($this->reviews->update($schedule, $request->changes()));
    }

    /** Removes the item from revision; its logs go with it. */
    public function destroy(RevisionSchedule $schedule): Response
    {
        Gate::authorize('delete', $schedule);
        $schedule->delete();

        return response()->noContent();
    }

    /**
     * @return list<int>
     */
    private function states(mixed $value): array
    {
        return array_map(function (mixed $label) {
            $state = ScheduleState::fromLabel((string) $label);
            if (! $state) {
                throw ValidationException::withMessages(['filter.state' => 'The state must be one of: '.implode(', ', ScheduleState::labels()).'.']);
            }

            return $state->value;
        }, array_values((array) $value));
    }

    /**
     * Risk = 1 - R(now) and R falls as elapsed/stability grows, so each bucket is a range of
     * elapsed days / stability: R(t, S) = r ⇔ t = S·ratio(r). New items (no stability) have no risk.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function filterRisk(Builder $query, mixed $value): void
    {
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s');
        $elapsed = 'TIMESTAMPDIFF(SECOND, last_reviewed_at, ?) / 86400';

        $query->whereNotNull('stability')->whereNotNull('last_reviewed_at')
            ->where('state', '!=', ScheduleState::New)
            ->where(function (Builder $q) use ($value, $now, $elapsed) {
                foreach ((array) $value as $label) {
                    $bucket = ForgettingRisk::tryFrom((string) $label)
                        ?? throw ValidationException::withMessages(['filter.risk' => 'The risk must be low, medium or high.']);

                    $q->orWhere(function (Builder $b) use ($bucket, $now, $elapsed) {
                        $b->whereRaw("$elapsed >= ? * stability", [$now, $this->scheduler->elapsedRatioFor(1 - $bucket->lowerBound())]);
                        if (($upper = $bucket->upperBound()) !== null) {
                            $b->whereRaw("$elapsed < ? * stability", [$now, $this->scheduler->elapsedRatioFor(1 - $upper)]);
                        }
                    });
                }
            });
    }
}
