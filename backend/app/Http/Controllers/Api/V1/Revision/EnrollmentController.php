<?php

namespace App\Http\Controllers\Api\V1\Revision;

use App\Enums\QuestionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Revision\EnrollRequest;
use App\Http\Resources\V1\Revision\ScheduleResource;
use App\Models\Question;
use App\Services\Revision\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Adding questions and cards to the user's revision. Idempotent. */
class EnrollmentController extends Controller
{
    public function __construct(private ReviewService $reviews) {}

    /** POST /questions/{question}/revision: 201 when added, 200 when it already was. */
    public function question(Request $request, Question $question): JsonResponse
    {
        Gate::authorize('view', $question);

        if ($question->status !== QuestionStatus::Approved || ! $question->topic()->exists()) {
            throw ValidationException::withMessages(['question' => 'Only approved questions can be added to revision.']);
        }

        [$schedule, $created] = $this->reviews->enroll($request->user(), $question);

        return (new ScheduleResource($schedule))->response()->setStatusCode($created ? 201 : 200);
    }

    /** POST /revision/enroll: many questions and/or cards at once. */
    public function bulk(EnrollRequest $request): JsonResponse
    {
        $counts = $this->reviews->enrollMany($request->user(), $request->questionTopics(), $request->flashcardTopics());

        return response()->json(['data' => $counts]);
    }
}
