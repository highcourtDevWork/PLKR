<?php

namespace App\Http\Requests\V1\Quizzes;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Start a saved quiz (`quiz_id`) or a quick quiz (the settings directly). */
class StartAttemptRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->has('quiz_id')) {
            return [
                'quiz_id' => ['required', 'integer', Rule::exists('quizzes', 'id')->where('user_id', $this->user()->id)->whereNull('deleted_at')],
            ];
        }

        return ['title' => ['nullable', 'string', 'max:150'], ...QuizSettingsRules::rules()];
    }

    public function quiz(): ?Quiz
    {
        return $this->has('quiz_id') ? Quiz::find($this->integer('quiz_id')) : null;
    }

    /**
     * Settings for QuizAttemptService::start, from the saved quiz or the request.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $quiz = $this->quiz();
        if (! $quiz) {
            return $this->validated();
        }

        return [
            'title' => $quiz->title,
            'scope_type' => $quiz->scope_type->value,
            'scope_id' => $quiz->scope_id,
            'mode' => $quiz->mode->value,
            'question_count' => $quiz->question_count,
            'time_limit_seconds' => $quiz->time_limit_seconds,
            ...($quiz->config ?? []),
        ];
    }
}
