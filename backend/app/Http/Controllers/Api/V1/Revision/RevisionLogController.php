<?php

namespace App\Http\Controllers\Api\V1\Revision;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Revision\RevisionLogResource;
use App\Models\RevisionLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Review history, newest first. from/to are local dates (users.timezone), both inclusive. */
class RevisionLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'filter.from' => ['date_format:Y-m-d'],
            'filter.to' => ['date_format:Y-m-d'],
            'filter.topic_id' => ['integer'],
        ]);

        $user = $request->user();
        $localDay = fn (mixed $date) => CarbonImmutable::createFromFormat('!Y-m-d', (string) $date, $user->timezone);

        $logs = QueryBuilder::for(RevisionLog::where('user_id', $user->id)->with(['schedule.flashcard', 'schedule.question']))
            ->allowedFilters(
                AllowedFilter::callback('from', fn (Builder $q, mixed $date) => $q->where('reviewed_at', '>=', $localDay($date)?->utc()->format('Y-m-d H:i:s'))),
                AllowedFilter::callback('to', fn (Builder $q, mixed $date) => $q->where('reviewed_at', '<', $localDay($date)?->addDay()->utc()->format('Y-m-d H:i:s'))),
                AllowedFilter::callback('topic_id', fn (Builder $q, mixed $id) => $q->whereHas('schedule', fn (Builder $s) => $s->where('topic_id', $id))),
            )
            ->allowedSorts('reviewed_at')
            ->defaultSort('-reviewed_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return RevisionLogResource::collection($logs);
    }
}
