<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Ai\StoreConversationRequest;
use App\Http\Resources\V1\Ai\AiConversationResource;
use App\Models\AiConversation;
use App\Services\Ai\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ConversationController extends Controller
{
    public function __construct(private ConversationService $conversations) {}

    /** Own conversations, most recently active first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $conversations = QueryBuilder::for($request->user()->aiConversations()->with('context')->getQuery())
            ->allowedFilters(AllowedFilter::exact('purpose'))
            ->allowedSorts('updated_at', 'created_at')
            ->defaultSort('-updated_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return AiConversationResource::collection($conversations);
    }

    public function store(StoreConversationRequest $request): JsonResponse
    {
        $conversation = $this->conversations->create($request->user(), $request->validated());

        return (new AiConversationResource($conversation->load('context')))->response()->setStatusCode(201);
    }

    /** With the newest messages (capped), oldest first. */
    public function show(AiConversation $conversation): AiConversationResource
    {
        Gate::authorize('view', $conversation);

        $messages = $conversation->messages()
            ->latest('id')
            ->limit((int) config('learnos_ai.conversation_message_cap'))
            ->get()
            ->reverse()
            ->values();

        return new AiConversationResource($conversation->load('context')->setRelation('messages', $messages));
    }

    public function update(Request $request, AiConversation $conversation): AiConversationResource
    {
        Gate::authorize('update', $conversation);
        $conversation->update($request->validate(['title' => ['required', 'string', 'max:200']]));

        return new AiConversationResource($conversation->load('context'));
    }

    public function destroy(AiConversation $conversation): Response
    {
        Gate::authorize('delete', $conversation);
        $conversation->delete();

        return response()->noContent();
    }
}
