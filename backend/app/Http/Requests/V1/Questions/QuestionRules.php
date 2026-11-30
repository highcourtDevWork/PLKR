<?php

namespace App\Http\Requests\V1\Questions;

use App\Enums\QuestionCategory;
use App\Enums\QuestionType;
use Illuminate\Validation\Rule;

/** Content rules of a question, shared by QuestionRequest and the validation of AI-generated questions. */
final class QuestionRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function content(): array
    {
        return [
            'type' => ['required', Rule::enum(QuestionType::class)],
            'category' => ['required', Rule::enum(QuestionCategory::class)],
            'difficulty' => ['required', 'integer', 'between:1,5'],
            'stem' => ['required', 'string', 'max:10000'],
            'expected_answer' => ['nullable', 'string', 'max:100000'],
            'explanation' => ['nullable', 'string', 'max:10000'],
            'references' => ['nullable', 'array', 'max:10'],
            'references.*.title' => ['required', 'string', 'max:200'],
            'references.*.url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'code_language' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9+#.-]+$/'],
            'starter_code' => ['nullable', 'string', 'max:20000'],
            'options' => ['array', 'max:10'],
            'options.*.body' => ['required', 'string', 'max:2000'],
            'options.*.is_correct' => ['required', 'boolean'],
            'options.*.explanation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The per-type option rules: why this set of options is invalid for the type, or null when it's fine.
     *
     * @param  array<int, array<string, mixed>>  $options
     */
    public static function optionsError(QuestionType $type, array $options): ?string
    {
        $count = count($options);
        $correct = count(array_filter($options, fn (array $o) => filter_var($o['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)));

        return match (true) {
            ! $type->hasOptions() => $count > 0 ? 'Open questions have no options.' : null,
            $type === QuestionType::TrueFalse && $count !== 2 => 'A true/false question has exactly 2 options.',
            $count < 2 => 'Add at least 2 options.',
            $type->hasSingleAnswer() && $correct !== 1 => 'Mark exactly 1 option as correct.',
            $correct < 1 => 'Mark at least 1 option as correct.',
            default => null,
        };
    }
}
