<?php

namespace App\Http\Requests\V1\Questions;

use App\Enums\QuestionStatus;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Topic;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST /questions) and partial update (PATCH /questions/{question}).
 * Option rules depend on the type, so they are checked after the field rules, against the type the
 * question will have (sent, or kept from the stored question) and the options it will have.
 */
class QuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($question = $this->question()) {
            Gate::authorize('update', $question);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            // Own topics and system topics; anything else is reported as invalid, not as 404.
            'topic_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $topic = Topic::find($value);
                if (! $topic || Gate::denies('view', $topic)) {
                    $fail('The selected topic is invalid.');
                }
            }],
            ...QuestionRules::content(),
            'status' => [Rule::in(array_map(fn (QuestionStatus $s) => $s->value, QuestionStatus::userSettable()))],
            'tag_ids' => ['array', 'max:20'],
            'tag_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')->where('user_id', $this->user()->id)],
        ];

        if ($this->question()) {
            // PATCH: every top-level field is optional (nested option and reference rules still apply when sent).
            foreach ($rules as $field => $fieldRules) {
                if (! str_contains($field, '.')) {
                    $rules[$field] = ['sometimes', ...$fieldRules];
                }
            }
        }

        return $rules;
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

            $type = $this->has('type') ? QuestionType::from($this->string('type')->toString()) : $this->question()?->type;
            if (! $type) {
                return;
            }

            // Without options in the request: a choice question keeps its stored options (checked against the
            // new type), and a question that becomes open loses them.
            $options = match (true) {
                $this->has('options') => array_values($this->input('options', [])),
                $type->hasOptions() && $this->question()?->type->hasOptions() => $this->question()->options()->get(['is_correct'])->toArray(),
                default => [],
            };

            if ($error = QuestionRules::optionsError($type, $options)) {
                $validator->errors()->add('options', $error);
            }
        }];
    }

    public function question(): ?Question
    {
        $question = $this->route('question');

        return $question instanceof Question ? $question : null;
    }
}
