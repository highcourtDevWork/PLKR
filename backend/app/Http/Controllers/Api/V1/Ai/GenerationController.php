<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Ai\StoreGenerationRequest;
use App\Http\Resources\V1\Ai\AiGenerationResource;
use App\Models\AiGeneration;
use App\Services\Ai\GenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class GenerationController extends Controller
{
    /** Own generations, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $generations = QueryBuilder::for($request->user()->aiGenerations()->with('topic:id,title')->getQuery())
            ->allowedFilters(AllowedFilter::exact('status'), AllowedFilter::exact('kind'), AllowedFilter::exact('topic_id'))
            ->allowedSorts('created_at')
            ->defaultSort('-created_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return AiGenerationResource::collection($generations);
    }

    /** 202: the generation is queued; poll GET /ai/generations/{id}. */
    public function store(StoreGenerationRequest $request, GenerationService $generations): JsonResponse
    {
        $generation = $generations->request($request->user(), $request->kind(), $request->topic(), $request->params());

        return (new AiGenerationResource($generation->refresh()->load('topic:id,title')))->response()->setStatusCode(202);
    }

    public function show(AiGeneration $generation): AiGenerationResource
    {
        Gate::authorize('view', $generation);

        return new AiGenerationResource($generation->load('topic:id,title'));
    }
}
