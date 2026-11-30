<?php

namespace App\Services\Quizzes;

use App\Enums\QuestionType;

/**
 * Grades one answer. Pure: no database or framework calls.
 * Choice questions are all-or-nothing: the selected set must equal the correct set.
 * Open questions can't be graded automatically, except an empty answer, which scores 0.
 */
class AnswerGrader
{
    /**
     * @param  list<int>  $correctOptionIds
     * @param  list<int>|null  $selectedOptionIds
     * @return array{is_correct: bool, score: float}|null null = needs self-grading
     */
    public function grade(QuestionType $type, array $correctOptionIds, ?array $selectedOptionIds, ?string $answerText): ?array
    {
        if ($type->hasOptions()) {
            $selected = array_values(array_unique(array_map('intval', $selectedOptionIds ?? [])));
            sort($selected);
            $correct = $correctOptionIds;
            sort($correct);
            $isCorrect = $selected !== [] && $selected === $correct;

            return ['is_correct' => $isCorrect, 'score' => $isCorrect ? 1.0 : 0.0];
        }

        if (trim((string) $answerText) === '') {
            return ['is_correct' => false, 'score' => 0.0];
        }

        return null;
    }

    /**
     * A self-grade of 1 counts as correct; 0.5 is partly correct.
     *
     * @return array{is_correct: bool, score: float}
     */
    public function selfGrade(float $score): array
    {
        return ['is_correct' => $score >= 1.0, 'score' => $score];
    }
}
