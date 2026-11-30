<?php

namespace App\Http\Middleware;

use App\Services\Ai\AiBudget;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\AiNotConfigured;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Guards endpoints that call the model: 503 when no provider key is set, 429 when today's budget is used up. */
class EnsureAiAvailable
{
    public function __construct(
        private LlmClient $llm,
        private AiBudget $budget,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->llm->isConfigured()) {
            throw new AiNotConfigured;
        }

        $this->budget->ensureAvailable($request->user());

        return $next($request);
    }
}
