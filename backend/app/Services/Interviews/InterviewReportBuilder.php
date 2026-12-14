<?php

namespace App\Services\Interviews;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Enums\InterviewStatus;
use App\Models\AiGeneration;
use App\Models\InterviewResponse;
use App\Models\InterviewSession;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\GenerationFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The debrief of an ended interview. The overall score (0-100) and weak topics are computed from the per-answer
 * scores; the rubric, summary, strengths, weaknesses and recommendations come from one AI call. A failed call
 * leaves the session in `evaluating`, so the report can be requested again.
 */
class InterviewReportBuilder
{
    public const PROMPT = 'interview_report/v1';

    /** Topics whose answers average below this score (0-10) are weak. */
    public const WEAK_BELOW = 6;

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
    ) {}

    public function build(InterviewSession $session): InterviewSession
    {
        if ($session->status !== InterviewStatus::Evaluating) {
            throw new ConflictHttpException($session->isInProgress() ? 'End the interview first.' : 'The report is already written.');
        }

        $responses = $session->responses()->with('topic:id,title')->get();
        $answered = $responses->filter(fn (InterviewResponse $r) => $r->isAnswered() && $r->score !== null)->values();
        $closing = $session->report['closing'] ?? null;

        $report = [
            'closing' => $closing,
            'answered' => $answered->count(),
            'asked' => $responses->count(),
            'weak_topics' => $this->weakTopics($answered),
            'rubric' => null,
            'summary' => 'No answers were given, so there is nothing to evaluate.',
            'strengths' => [],
            'weaknesses' => [],
            'recommendations' => [],
        ];
        $generation = null;

        if ($answered->isNotEmpty()) {
            $transcript = $answered->map(fn (InterviewResponse $r) => array_filter([
                'type' => $r->kind->value,
                'interviewer' => $r->prompt,
                'candidate_answer' => $r->answer_text,
                'candidate_code' => $r->code,
                'stated_time_complexity' => $r->stated_time_complexity,
                'stated_space_complexity' => $r->stated_space_complexity,
                'score' => $r->score,
                'feedback' => $r->evaluation['feedback'] ?? null,
            ], fn ($v) => $v !== null))->all();

            $response = $this->llm->structured(
                $this->prompts->render(self::PROMPT, ['track' => $session->track->label(), 'seniority' => $session->seniority->value]),
                [LlmMessage::user("Write the debrief of this interview.\n\n".PromptLibrary::data('transcript', (string) json_encode($transcript, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))],
                fn (JsonSchema $s) => [
                    'rubric' => $s->object([
                        'correctness' => $s->integer()->min(1)->max(5)->required(),
                        'depth' => $s->integer()->min(1)->max(5)->required(),
                        'communication' => $s->integer()->min(1)->max(5)->required(),
                        'problem_solving' => $s->integer()->min(1)->max(5)->required(),
                    ])->withoutAdditionalProperties()->required(),
                    'summary' => $s->string()->required(),
                    'strengths' => $s->array()->items($s->string())->required(),
                    'weaknesses' => $s->array()->items($s->string())->required(),
                    'recommendations' => $s->array()->items($s->string())->required(),
                ],
                LlmOptions::sync(),
            );

            $validator = Validator::make($response->data, [
                'rubric' => ['required', 'array'],
                'rubric.correctness' => ['required', 'integer', 'between:1,5'],
                'rubric.depth' => ['required', 'integer', 'between:1,5'],
                'rubric.communication' => ['required', 'integer', 'between:1,5'],
                'rubric.problem_solving' => ['required', 'integer', 'between:1,5'],
                'summary' => ['required', 'string', 'max:3000'],
                'strengths' => ['present', 'array', 'max:5'],
                'strengths.*' => ['string', 'max:500'],
                'weaknesses' => ['present', 'array', 'max:5'],
                'weaknesses.*' => ['string', 'max:500'],
                'recommendations' => ['present', 'array', 'max:5'],
                'recommendations.*' => ['string', 'max:500'],
            ]);
            if ($response->data === [] || $validator->fails()) {
                throw new GenerationFailed('The AI returned an invalid interview report.');
            }
            $report = [...$report, ...$validator->validated()];

            $generation = new AiGeneration;
            $generation->user_id = $session->user_id;
            $generation->kind = AiGenerationKind::InterviewReport;
            $generation->params = ['interview_session_id' => $session->id, 'prompt' => self::PROMPT];
            $generation->status = AiGenerationStatus::Succeeded;
            $generation->output = ['interview_session_id' => $session->id];
            $generation->provider = $response->provider;
            $generation->model = $response->model;
            $generation->input_tokens = $response->inputTokens;
            $generation->output_tokens = $response->outputTokens;
            $generation->completed_at = now();
        }

        return DB::transaction(function () use ($session, $answered, $report, $generation) {
            $generation?->save();
            $session->overall_score = $answered->isEmpty() ? null : (string) round($answered->avg('score') * 10, 2);
            $session->report = $report;
            $session->status = InterviewStatus::Completed;
            $session->save();

            return $session;
        });
    }

    /**
     * Topics with an average answer score below WEAK_BELOW, weakest first.
     *
     * @param  Collection<int, InterviewResponse>  $answered
     * @return list<array{topic_id: int, title: string|null, average: float}>
     */
    private function weakTopics(Collection $answered): array
    {
        return $answered
            ->filter(fn (InterviewResponse $r) => $r->topic_id !== null)
            ->groupBy('topic_id')
            ->map(fn ($group, $topicId) => [
                'topic_id' => (int) $topicId,
                'title' => $group->first()->topic?->title,
                'average' => round((float) $group->avg('score'), 1),
            ])
            ->filter(fn (array $t) => $t['average'] < self::WEAK_BELOW)
            ->sortBy('average')
            ->values()
            ->all();
    }
}
