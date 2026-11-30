<?php

namespace App\Services\Ai\Tasks;

use App\Models\AiGeneration;
use App\Models\QuizAttempt;
use App\Models\UserAnswer;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\GenerationFailed;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Quizzes\QuizAttemptService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;

/**
 * Grades the attempt's written answers that wait for a grade, in one call: score 0 / 0.5 / 1 and Markdown
 * feedback per answer. Applied all at once through QuizAttemptService, which recalculates the attempt.
 */
class GradeOpenAnswers extends GenerationTask
{
    public const PROMPT = 'grade_answers/v1';

    public function __construct(
        LlmClient $llm,
        PromptLibrary $prompts,
        private QuizAttemptService $attempts,
    ) {
        parent::__construct($llm, $prompts);
    }

    public function run(AiGeneration $generation): array
    {
        $attempt = QuizAttempt::where('user_id', $generation->user_id)->find($generation->subject_id)
            ?? throw new GenerationFailed('The quiz attempt no longer exists.');

        $answers = $this->attempts->ungradedOpenAnswers($attempt);
        if ($answers->isEmpty()) {
            // Everything was graded meanwhile (e.g. self-graded): nothing to ask.
            return ['attempt_id' => $attempt->id, 'graded_answer_ids' => []];
        }

        // JSON-encoded inside the data block: the learner's text can't break out of its field.
        $items = $answers->map(fn (UserAnswer $a) => [
            'answer_id' => $a->id,
            'question' => $a->question->stem,
            'expected_answer' => $a->question->expected_answer,
            'learner_answer' => $a->answer_text,
        ])->all();

        $ids = $answers->pluck('id')->all();
        $data = $this->ask(
            $generation,
            $this->prompts->render(self::PROMPT),
            "Grade these answers.\n\n".PromptLibrary::data('answers', (string) json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            fn (JsonSchema $s) => [
                'grades' => $s->array()->required()->items($s->object([
                    'answer_id' => $s->integer()->enum($ids)->required(),
                    'score' => $s->number()->enum([0, 0.5, 1])->required(),
                    'feedback' => $s->string()->required(),
                ])->withoutAdditionalProperties()),
            ],
        );

        $grades = $this->validate($data, [
            'grades' => ['required', 'array', 'list', 'size:'.count($ids)],
            'grades.*' => ['array'],
            'grades.*.answer_id' => ['required', 'integer', 'distinct', Rule::in($ids)],
            'grades.*.score' => ['required', 'numeric', Rule::in([0, 0.5, 1])],
            'grades.*.feedback' => ['required', 'string', 'max:5000'],
        ])['grades'];

        $byAnswer = [];
        foreach ($grades as $grade) {
            $byAnswer[(int) $grade['answer_id']] = ['score' => (float) $grade['score'], 'feedback' => $grade['feedback']];
        }

        return ['attempt_id' => $attempt->id, 'graded_answer_ids' => $this->attempts->applyAiGrades($attempt, $byAnswer)];
    }
}
