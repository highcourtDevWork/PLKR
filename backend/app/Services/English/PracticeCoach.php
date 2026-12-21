<?php

namespace App\Services\English;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\PracticeSubmission;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\GenerationFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * AI feedback on a practice submission. The overall score (0-100) is computed here from the four ratings.
 * A failed call changes nothing, so feedback can be requested again.
 */
class PracticeCoach
{
    public const PROMPT = 'english_feedback/v1';

    private const RATINGS = ['grammar', 'vocabulary', 'clarity', 'tone'];

    /** The corrected text can be as long as the submission, so this needs more room than a chat reply. */
    private const MAX_TOKENS = 4096;

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
    ) {}

    public function review(PracticeSubmission $submission): PracticeSubmission
    {
        if ($submission->feedback !== null) {
            throw new ConflictHttpException('This text already has feedback.');
        }

        $prompt = $submission->prompt;
        $parts = [
            PromptLibrary::data('exercise', $prompt ? "{$prompt->title}\n\n{$prompt->body}" : 'None: the learner sent their own text.'),
            PromptLibrary::data('learner_text', $submission->response_text),
        ];

        $response = $this->llm->structured(
            $this->prompts->render(self::PROMPT, [
                'activity' => $submission->kind->description(),
                'source' => $submission->is_spoken
                    ? 'The text was spoken and transcribed by software. Ignore punctuation, capital letters and spelling, and do not judge pronunciation.'
                    : 'The text was typed. Correct spelling and punctuation too.',
            ]),
            [LlmMessage::user("Give feedback on my English.\n\n".implode("\n\n", $parts))],
            fn (JsonSchema $s) => [
                'ratings' => $s->object(array_map(
                    fn () => $s->integer()->min(1)->max(5)->required(),
                    array_flip(self::RATINGS),
                ))->withoutAdditionalProperties()->required(),
                'summary' => $s->string()->required(),
                'corrected_text' => $s->string()->required(),
                'corrections' => $s->array()->items($s->object([
                    'original' => $s->string()->required(),
                    'corrected' => $s->string()->required(),
                    'reason' => $s->string()->required(),
                ])->withoutAdditionalProperties())->required(),
                'strengths' => $s->array()->items($s->string())->required(),
                'improvements' => $s->array()->items($s->string())->required(),
            ],
            new LlmOptions(self::MAX_TOKENS, LlmOptions::sync()->timeout),
        );

        $validator = Validator::make($response->data, [
            'ratings' => ['required', 'array:'.implode(',', self::RATINGS), 'required_array_keys:'.implode(',', self::RATINGS)],
            'ratings.*' => ['integer', 'between:1,5'],
            'summary' => ['required', 'string', 'max:2000'],
            'corrected_text' => ['required', 'string', 'max:8000'],
            'corrections' => ['present', 'array', 'max:20'],
            'corrections.*.original' => ['required', 'string', 'max:1000'],
            'corrections.*.corrected' => ['present', 'string', 'max:1000'],
            'corrections.*.reason' => ['required', 'string', 'max:1000'],
            'strengths' => ['present', 'array', 'max:10'],
            'strengths.*' => ['string', 'max:500'],
            'improvements' => ['present', 'array', 'max:10'],
            'improvements.*' => ['string', 'max:500'],
        ]);
        if ($response->data === [] || $validator->fails()) {
            throw new GenerationFailed('The AI returned invalid feedback.');
        }
        $feedback = $validator->validated();

        return DB::transaction(function () use ($submission, $feedback, $response) {
            $generation = new AiGeneration;
            $generation->user_id = $submission->user_id;
            $generation->kind = AiGenerationKind::EnglishFeedback;
            $generation->params = ['practice_submission_id' => $submission->id, 'prompt' => self::PROMPT];
            $generation->status = AiGenerationStatus::Succeeded;
            $generation->output = ['practice_submission_id' => $submission->id];
            $generation->provider = $response->provider;
            $generation->model = $response->model;
            $generation->input_tokens = $response->inputTokens;
            $generation->output_tokens = $response->outputTokens;
            $generation->completed_at = now();
            $generation->save();

            $submission->feedback = $feedback;
            $submission->score = (int) round(array_sum($feedback['ratings']) / count(self::RATINGS) * 20);
            $submission->evaluated_at = now();
            $submission->save();

            return $submission;
        });
    }
}
