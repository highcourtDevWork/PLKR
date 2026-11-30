<?php

namespace App\Http\Controllers\Api\V1\Revision;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Revision\QueueRequest;
use App\Http\Requests\V1\Revision\ReviewRequest;
use App\Http\Resources\V1\Revision\QueueItemResource;
use App\Http\Resources\V1\Revision\ReviewOutcomeResource;
use App\Models\RevisionSchedule;
use App\Services\Revision\ReviewQueueService;
use App\Services\Revision\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The review session: queue, recording reviews, and the small counts and forecast views. */
class RevisionController extends Controller
{
    public function __construct(
        private ReviewQueueService $queue,
        private ReviewService $reviews,
    ) {}

    public function queue(QueueRequest $request): AnonymousResourceCollection
    {
        $now = CarbonImmutable::now();
        $result = $this->queue->queue($request->user(), $request->limit(), $request->topicIds(), $now);

        return QueueItemResource::collection($result['items'])->additional(['meta' => [
            'counts' => $result['counts'],
            'next_due_at' => $result['next_due_at']?->toIso8601ZuluString(),
            'server_now' => $now->toIso8601ZuluString(),
        ]]);
    }

    /** Another user's schedule, or one whose item was deleted, is a 404. A suspended one is a 409. */
    public function review(ReviewRequest $request): ReviewOutcomeResource
    {
        $user = $request->user();
        $schedule = RevisionSchedule::where('user_id', $user->id)->active()->findOrFail($request->integer('schedule_id'));

        $outcome = $this->reviews->review($schedule, $request->rating(), $request->integer('duration_ms'), $request->answer(), $user);

        return new ReviewOutcomeResource($outcome);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->queue->summary($request->user(), CarbonImmutable::now())]);
    }

    public function forecast(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->queue->forecast($user, CarbonImmutable::now()),
            'meta' => ['timezone' => $user->timezone],
        ]);
    }
}
