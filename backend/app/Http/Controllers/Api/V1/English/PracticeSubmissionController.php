<?php

namespace App\Http\Controllers\Api\V1\English;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\English\PracticeSubmissionRequest;
use App\Http\Resources\V1\English\PracticeSubmissionResource;
use App\Models\PracticeSubmission;
use App\Services\English\PracticeCoach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Saving a text never calls the AI, so nothing is lost when the AI is off or fails; feedback is a second step. */
class PracticeSubmissionController extends Controller
{
    /** History, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PracticeSubmissionResource::collection($request->user()->practiceSubmissions()
            ->with('prompt')
            ->latest()
            ->latest('id')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString());
    }

    public function store(PracticeSubmissionRequest $request): JsonResponse
    {
        $submission = $request->user()->practiceSubmissions()->create($request->submission());

        return (new PracticeSubmissionResource($submission->load('prompt')))->response()->setStatusCode(201);
    }

    public function show(PracticeSubmission $submission): PracticeSubmissionResource
    {
        Gate::authorize('view', $submission);

        return new PracticeSubmissionResource($submission->load('prompt'));
    }

    /** AI feedback, once per submission (retry after a failure). */
    public function feedback(PracticeSubmission $submission, PracticeCoach $coach): PracticeSubmissionResource
    {
        Gate::authorize('update', $submission);

        return new PracticeSubmissionResource($coach->review($submission->load('prompt')));
    }
}
