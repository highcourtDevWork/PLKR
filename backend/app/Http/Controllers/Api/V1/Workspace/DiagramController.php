<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Workspace\DiagramRequest;
use App\Http\Requests\V1\Workspace\DraftDiagramRequest;
use App\Http\Resources\V1\Workspace\DiagramResource;
use App\Models\Diagram;
use App\Models\Topic;
use App\Services\Ai\Tasks\DraftDiagram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The topic page's Diagram tab. Diagrams are private, so lists only contain the user's own. */
class DiagramController extends Controller
{
    public function index(Request $request, Topic $topic): AnonymousResourceCollection
    {
        Gate::authorize('view', $topic);

        return DiagramResource::collection(
            $topic->diagrams()->where('user_id', $request->user()->id)->latest('updated_at')->latest('id')->get()
        );
    }

    public function store(DiagramRequest $request, Topic $topic): JsonResponse
    {
        $diagram = new Diagram($request->validated());
        $diagram->user_id = $request->user()->id;
        $diagram->topic_id = $topic->id;
        $diagram->save();

        return (new DiagramResource($diagram))->response()->setStatusCode(201);
    }

    public function update(DiagramRequest $request, Diagram $diagram): DiagramResource
    {
        $diagram->update($request->validated());

        return new DiagramResource($diagram);
    }

    public function destroy(Diagram $diagram): Response
    {
        Gate::authorize('delete', $diagram);
        $diagram->delete();

        return response()->noContent();
    }

    /** AI draft (not saved). Rate-limited; 503 without a key; 429 over the daily budget. */
    public function draft(DraftDiagramRequest $request, Topic $topic, DraftDiagram $draft): JsonResponse
    {
        $result = $draft->run($request->user(), $topic, $request->validated('focus'));

        return response()->json(['data' => [
            'source' => $result['source'],
            'generation_id' => $result['generation']->id,
        ]]);
    }
}
