<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Ai\AiMessageResource;
use App\Models\AiConversation;
use App\Services\Ai\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    /** Sends a user turn and returns it with the assistant's reply (synchronous). */
    public function store(Request $request, AiConversation $conversation, ConversationService $conversations): JsonResponse
    {
        Gate::authorize('update', $conversation);
        $content = $request->validate(['content' => ['required', 'string', 'max:10000']])['content'];

        $turn = $conversations->reply($conversation, $request->user(), $content);

        return response()->json(['data' => [
            'user_message' => new AiMessageResource($turn['user']),
            'assistant_message' => new AiMessageResource($turn['assistant']),
        ]], 201);
    }
}
