<?php

namespace App\Http\Resources\V1\Quizzes;

use App\Models\QuestionOption;
use App\Models\QuizAttempt;
use App\Models\UserAnswer;
use Illuminate\Http\Request;

/**
 * An attempt with its questions and the user's answers. Load `answers.question.options` first.
 *
 * While the attempt is in progress, nothing about correctness is sent: no is_correct, expected answer,
 * explanation or references. Those appear in `result` once the attempt is submitted.
 *
 * @mixin QuizAttempt
 */
class QuizAttemptDetailResource extends QuizAttemptResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $revealed = ! $this->isInProgress();

        return [
            ...parent::toArray($request),
            'server_now' => now()->toIso8601ZuluString(), // lets the client correct its clock for the countdown
            'answered_count' => $this->answers->filter(fn (UserAnswer $a) => $a->isAnswered())->count(),
            'questions' => $this->answers->map(fn (UserAnswer $answer) => $this->item($answer, $revealed))->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(UserAnswer $answer, bool $revealed): array
    {
        $question = $answer->question;
        // Options in a stable order per attempt, different between attempts.
        $options = $question->options->sortBy(fn (QuestionOption $o) => crc32($this->id.':'.$o->id))->values();

        return [
            'position' => $answer->position,
            'question' => [
                'id' => $question->id,
                'type' => $question->type,
                'category' => $question->category,
                'difficulty' => $question->difficulty,
                'stem' => $question->stem,
                'code_language' => $question->code_language,
                'starter_code' => $question->starter_code,
                'options' => $options->map(fn (QuestionOption $o) => $revealed
                    ? ['id' => $o->id, 'body' => $o->body, 'explanation' => $o->explanation]
                    : ['id' => $o->id, 'body' => $o->body]),
            ],
            'answer' => [
                'selected_option_ids' => $answer->selected_option_ids ?? [],
                'answer_text' => $answer->answer_text,
                'answered_at' => $answer->answered_at?->toIso8601ZuluString(),
            ],
            'result' => $revealed ? [
                'is_correct' => $answer->is_correct,
                'score' => $answer->score !== null ? (float) $answer->score : null,
                'graded_by' => $answer->graded_by,
                'ai_feedback' => $answer->ai_feedback,
                'correct_option_ids' => $options->where('is_correct', true)->pluck('id')->values(),
                'expected_answer' => $question->expected_answer,
                'explanation' => $question->explanation,
                'references' => $question->references ?? [],
            ] : null,
        ];
    }
}
