<?php

namespace App\Http\Controllers\Api\V1\Interviews;

use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Interviews\AnswerInterviewRequest;
use App\Http\Requests\V1\Interviews\StartInterviewRequest;
use App\Http\Resources\V1\Interviews\InterviewSessionResource;
use App\Models\InterviewSession;
use App\Services\Interviews\InterviewConductor;
use App\Services\Interviews\InterviewReportBuilder;
use App\Services\Interviews\InterviewSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Mock interviews. Starting, answering and the report call the AI (rate-limited, 503 without a key,
 * 429 over the daily budget); listing, viewing and ending don't.
 */
class InterviewSessionController extends Controller
{
    public function __construct(private InterviewConductor $conductor) {}

    /** History, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $sessions = $request->user()->interviewSessions()
            ->with('profile')
            ->latest('started_at')
            ->latest('id')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return InterviewSessionResource::collection($sessions);
    }

    public function store(StartInterviewRequest $request): JsonResponse
    {
        $profile = $request->profile();
        if ($profile) {
            $session = $this->conductor->start($request->user(), $profile->track, $profile->seniority, $profile->settings, $profile);
        } else {
            $data = $request->validated();
            $track = InterviewTrack::from($data['track']);
            $session = $this->conductor->start($request->user(), $track, Seniority::from($data['seniority']), InterviewSettings::resolve($track, $data));
        }

        return $this->detail($session)->response()->setStatusCode(201);
    }

    public function show(InterviewSession $session): InterviewSessionResource
    {
        Gate::authorize('view', $session);

        return $this->detail($session);
    }

    /** Answer the current prompt: evaluated, then the next prompt (or the end of the interview). */
    public function answer(AnswerInterviewRequest $request, InterviewSession $session): InterviewSessionResource
    {
        return $this->detail($this->conductor->answer($request->user(), $session, $request->validated()));
    }

    /** End early. Follow with POST .../report. */
    public function end(InterviewSession $session): InterviewSessionResource
    {
        Gate::authorize('update', $session);

        return $this->detail($this->conductor->end($session));
    }

    /** Write the report of an ended interview (retry after a failed attempt). */
    public function report(InterviewSession $session, InterviewReportBuilder $reports): InterviewSessionResource
    {
        Gate::authorize('update', $session);

        return $this->detail($reports->build($session));
    }

    private function detail(InterviewSession $session): InterviewSessionResource
    {
        return new InterviewSessionResource($session->load(['profile', 'responses.topic:id,title']));
    }
}
