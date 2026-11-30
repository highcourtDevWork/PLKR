<?php

namespace App\Http\Requests\V1\Quizzes;

use App\Enums\QuestionType;
use App\Enums\QuizMode;
use App\Enums\QuizScope;
use Illuminate\Validation\Rule;

/**
 * Rules shared by saved quizzes and quick quizzes: what to draw questions from and how the attempt runs.
 * Whether the scope exists and is visible is checked when questions are picked (422 on scope_id).
 */
final class QuizSettingsRules
{
    public const MAX_QUESTIONS = 50;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'scope_type' => ['required', Rule::enum(QuizScope::class)],
            'scope_id' => ['required', 'integer', 'min:1'],
            'mode' => ['required', Rule::enum(QuizMode::class)],
            'question_count' => ['required', 'integer', 'between:1,'.self::MAX_QUESTIONS],
            'time_limit_seconds' => ['nullable', 'integer', 'between:60,14400'],
            'difficulty_min' => ['nullable', 'integer', 'between:1,5'],
            'difficulty_max' => ['nullable', 'integer', 'between:1,5', 'gte:difficulty_min'],
            'types' => ['nullable', 'array'],
            'types.*' => ['distinct', Rule::enum(QuestionType::class)],
        ];
    }
}
