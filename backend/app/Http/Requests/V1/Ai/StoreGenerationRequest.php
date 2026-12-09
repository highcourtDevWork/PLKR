<?php

namespace App\Http\Requests\V1\Ai;

use App\Enums\AiGenerationKind;
use App\Enums\QuestionType;
use App\Models\Topic;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** POST /ai/generations. params are validated per kind; unknown params are dropped. */
class StoreGenerationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'kind' => ['required', Rule::in(array_map(fn (AiGenerationKind $k) => $k->value, AiGenerationKind::requestable()))],
            // Own topics and system topics; anything else is reported as invalid, not as 404.
            'topic_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $topic = Topic::find($value);
                if (! $topic || Gate::denies('view', $topic)) {
                    $fail('The selected topic is invalid.');
                }
            }],
            'params' => ['nullable', 'array'],
        ];

        return [...$rules, ...match ($this->input('kind')) {
            'questions' => [
                'params' => ['required', 'array'],
                'params.count' => ['required', 'integer', 'between:1,10'],
                'params.difficulty' => ['required', 'integer', 'between:1,5'],
                'params.types' => ['required', 'array', 'min:1'],
                'params.types.*' => ['distinct', Rule::enum(QuestionType::class)],
                'params.focus' => ['nullable', 'string', 'max:500'],
            ],
            'flashcards' => [
                'params' => ['required', 'array'],
                'params.count' => ['required', 'integer', 'between:1,20'],
            ],
            'notes', 'examples' => [
                'params.focus' => ['nullable', 'string', 'max:500'],
            ],
            default => [],
        }];
    }

    public function kind(): AiGenerationKind
    {
        return AiGenerationKind::from($this->string('kind')->toString());
    }

    public function topic(): Topic
    {
        return Topic::findOrFail($this->integer('topic_id'));
    }

    /**
     * @return array<string, mixed>
     */
    public function params(): array
    {
        $params = $this->validated('params') ?? [];

        return match ($this->kind()) {
            AiGenerationKind::Questions => array_filter([
                'count' => (int) $params['count'],
                'difficulty' => (int) $params['difficulty'],
                'types' => array_values($params['types']),
                'focus' => filled($focus = Arr::get($params, 'focus')) ? $focus : null,
            ], fn (mixed $v): bool => $v !== null),
            AiGenerationKind::Flashcards => ['count' => (int) $params['count']],
            default => ['focus' => Arr::get($params, 'focus')],
        };
    }
}
