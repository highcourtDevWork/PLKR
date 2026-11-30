<?php

namespace App\Http\Controllers\Api\V1\Quizzes;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Quizzes\QuizRequest;
use App\Http\Resources\V1\Quizzes\QuizResource;
use App\Models\Quiz;
use App\Services\Quizzes\ScopeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Saved quiz definitions. A personal list stays small, so it isn't paginated. */
class QuizController extends Controller
{
    public function __construct(private ScopeTitles $scopeTitles) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $quizzes = $request->user()->quizzes()->withCount('attempts')->latest()->get();
        $this->scopeTitles->attach($quizzes);

        return QuizResource::collection($quizzes);
    }

    public function store(QuizRequest $request): QuizResource
    {
        return $this->respond($request->user()->quizzes()->create($request->quizAttributes()));
    }

    public function show(Quiz $quiz): QuizResource
    {
        Gate::authorize('view', $quiz);

        return $this->respond($quiz);
    }

    public function update(QuizRequest $request, Quiz $quiz): QuizResource
    {
        $quiz->update($request->quizAttributes());

        return $this->respond($quiz);
    }

    /** Past attempts stay in the history (quiz_id becomes null on a hard delete; soft delete keeps it). */
    public function destroy(Quiz $quiz): Response
    {
        Gate::authorize('delete', $quiz);
        $quiz->delete();

        return response()->noContent();
    }

    private function respond(Quiz $quiz): QuizResource
    {
        $this->scopeTitles->attach(collect([$quiz]));

        return new QuizResource($quiz);
    }
}
