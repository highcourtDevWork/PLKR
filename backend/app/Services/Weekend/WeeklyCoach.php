<?php

namespace App\Services\Weekend;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * An AI-written coaching summary of a finished week's report. Synchronous; recorded as a succeeded
 * `coach` generation (tokens count toward the daily budget) and stored on the plan.
 */
class WeeklyCoach
{
    public const PROMPT = 'weekly_coach/v1';

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
    ) {}

    public function run(User $user, WeeklyPlan $plan): WeeklyPlan
    {
        if (! $plan->isCompleted() || $plan->report === null) {
            throw new ConflictHttpException('Finish the week first.');
        }

        // Topic titles are user content, so the whole report goes in as data.
        $report = PromptLibrary::data('weekly_report', (string) json_encode($plan->report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $response = $this->llm->chat(
            $this->prompts->render(self::PROMPT),
            [LlmMessage::user("Here is my study week report.\n\n{$report}")],
            LlmOptions::sync(),
        );

        return DB::transaction(function () use ($user, $plan, $response) {
            $generation = new AiGeneration;
            $generation->user_id = $user->id;
            $generation->kind = AiGenerationKind::Coach;
            $generation->params = ['weekly_plan_id' => $plan->id, 'prompt' => self::PROMPT];
            $generation->status = AiGenerationStatus::Succeeded;
            $generation->output = ['summary' => $response->text];
            $generation->provider = $response->provider;
            $generation->model = $response->model;
            $generation->input_tokens = $response->inputTokens;
            $generation->output_tokens = $response->outputTokens;
            $generation->completed_at = now();
            $generation->save();

            $plan->coach_summary = $response->text;
            $plan->save();

            return $plan;
        });
    }
}
