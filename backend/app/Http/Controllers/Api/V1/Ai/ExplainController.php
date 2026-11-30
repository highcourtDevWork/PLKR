<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Ai\ExplainRequest;
use App\Http\Resources\V1\Notes\NoteResource;
use App\Services\Ai\Tasks\ExplainTopic;
use Illuminate\Http\JsonResponse;

class ExplainController extends Controller
{
    /** Synchronous: the explanation as Markdown, and the note when save_as_note is set. */
    public function __invoke(ExplainRequest $request, ExplainTopic $explain): JsonResponse
    {
        $result = $explain->run(
            $request->user(),
            $request->topic(),
            $request->validated('text'),
            $request->level(),
            $request->boolean('save_as_note'),
        );

        return response()->json(['data' => [
            'explanation' => $result['explanation'],
            'note' => $result['note'] ? new NoteResource($result['note']) : null,
            'generation_id' => $result['generation']->id,
            'input_tokens' => $result['generation']->input_tokens,
            'output_tokens' => $result['generation']->output_tokens,
        ]]);
    }
}
