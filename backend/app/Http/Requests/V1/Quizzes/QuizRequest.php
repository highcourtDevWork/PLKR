<?php

namespace App\Http\Requests\V1\Quizzes;

use App\Enums\QuizScope;
use App\Models\Quiz;
use App\Services\Quizzes\QuestionPicker;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/** Create and update a saved quiz. Updates send every field (the form always has them all). */
class QuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quiz = $this->route('quiz');
        if ($quiz instanceof Quiz) {
            Gate::authorize('update', $quiz);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:150'], ...QuizSettingsRules::rules()];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $scope = QuizScope::from($this->string('scope_type')->toString());
            if (app(QuestionPicker::class)->topicIds($this->user(), $scope, $this->integer('scope_id')) === null) {
                $validator->errors()->add('scope_id', 'The selected scope is invalid.');
            }
        }];
    }

    /**
     * The quiz columns, with the question filters folded into config.
     *
     * @return array<string, mixed>
     */
    public function quizAttributes(): array
    {
        $data = $this->validated();

        return [
            'title' => $data['title'],
            'scope_type' => $data['scope_type'],
            'scope_id' => $data['scope_id'],
            'mode' => $data['mode'],
            'question_count' => $data['question_count'],
            'time_limit_seconds' => $data['time_limit_seconds'] ?? null,
            'config' => [
                'difficulty_min' => $data['difficulty_min'] ?? null,
                'difficulty_max' => $data['difficulty_max'] ?? null,
                'types' => $data['types'] ?? null,
            ],
        ];
    }
}
