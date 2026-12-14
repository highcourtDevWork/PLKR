<?php

namespace App\Services\Ai\Tasks;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\CodeSolution;
use App\Models\User;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Support\Facades\DB;

/**
 * An AI review of a code solution (correctness, complexity, edge cases, interview tips). Synchronous;
 * stored on the solution and recorded as a succeeded `code_review` generation.
 */
class ReviewCode
{
    public const PROMPT = 'code_review/v1';

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
        private ContextBuilder $context,
    ) {}

    public function run(User $user, CodeSolution $solution): CodeSolution
    {
        $solution->loadMissing('topic');
        $parts = [
            $this->context->topic($solution->topic, $user),
            PromptLibrary::data('title', $solution->title),
            PromptLibrary::data('code', "Language: {$solution->language->label()}\n\n{$solution->code}"),
        ];

        $response = $this->llm->chat(
            $this->prompts->render(self::PROMPT),
            [LlmMessage::user("Review my code.\n\n".implode("\n\n", $parts))],
            LlmOptions::sync(),
        );

        return DB::transaction(function () use ($user, $solution, $response) {
            $generation = new AiGeneration;
            $generation->user_id = $user->id;
            $generation->kind = AiGenerationKind::CodeReview;
            $generation->topic_id = $solution->topic_id;
            $generation->params = ['code_solution_id' => $solution->id, 'prompt' => self::PROMPT];
            $generation->status = AiGenerationStatus::Succeeded;
            $generation->output = ['code_solution_id' => $solution->id];
            $generation->provider = $response->provider;
            $generation->model = $response->model;
            $generation->input_tokens = $response->inputTokens;
            $generation->output_tokens = $response->outputTokens;
            $generation->completed_at = now();
            $generation->save();

            $solution->review = $response->text;
            $solution->reviewed_at = now();
            $solution->save();

            return $solution;
        });
    }
}
