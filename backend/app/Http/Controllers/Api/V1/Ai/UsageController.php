<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiBudget;
use App\Services\Ai\Contracts\LlmClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsageController extends Controller
{
    /** Whether AI is available, and today's tokens against the daily budget. */
    public function __invoke(Request $request, LlmClient $llm, AiBudget $budget): JsonResponse
    {
        $user = $request->user();
        $used = $budget->usedToday($user);

        return response()->json(['data' => [
            'configured' => $llm->isConfigured(),
            'provider' => $llm->provider(),
            'model' => $llm->model(),
            'tokens_today' => $used,
            'daily_budget' => $budget->limit(),
            'remaining' => max(0, $budget->limit() - $used),
            'resets_at' => $budget->resetsAt($user)->toIso8601ZuluString(),
        ]]);
    }
}
