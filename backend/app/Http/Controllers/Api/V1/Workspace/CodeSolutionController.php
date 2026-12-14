<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Workspace\CodeSolutionRequest;
use App\Http\Resources\V1\Workspace\CodeSolutionResource;
use App\Models\CodeSolution;
use App\Models\Topic;
use App\Services\Ai\Tasks\ReviewCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The topic page's Code tab. Solutions are private, so lists only contain the user's own. */
class CodeSolutionController extends Controller
{
    public function index(Request $request, Topic $topic): AnonymousResourceCollection
    {
        Gate::authorize('view', $topic);

        return CodeSolutionResource::collection(
            $topic->codeSolutions()->where('user_id', $request->user()->id)->latest('updated_at')->latest('id')->get()
        );
    }

    public function store(CodeSolutionRequest $request, Topic $topic): JsonResponse
    {
        $solution = new CodeSolution($request->validated());
        $solution->user_id = $request->user()->id;
        $solution->topic_id = $topic->id;
        $solution->save();

        return (new CodeSolutionResource($solution))->response()->setStatusCode(201);
    }

    /** Changing the code keeps the last review; its reviewed_at shows how old it is. */
    public function update(CodeSolutionRequest $request, CodeSolution $solution): CodeSolutionResource
    {
        $solution->update($request->validated());

        return new CodeSolutionResource($solution);
    }

    public function destroy(CodeSolution $solution): Response
    {
        Gate::authorize('delete', $solution);
        $solution->delete();

        return response()->noContent();
    }

    /** AI review of the saved code. Rate-limited; 503 without a key; 429 over the daily budget. */
    public function review(Request $request, CodeSolution $solution, ReviewCode $review): CodeSolutionResource
    {
        Gate::authorize('update', $solution);

        return new CodeSolutionResource($review->run($request->user(), $solution));
    }
}
