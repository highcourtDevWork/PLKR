<?php

namespace App\Http\Requests\V1\Workspace;

use App\Enums\CodeLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Create (POST /topics/{topic}/code-solutions: anyone who can see the topic, also a system topic)
 * or update (PATCH /code-solutions/{solution}: the owner) a code solution.
 */
class CodeSolutionRequest extends FormRequest
{
    public const MAX_CODE = 50000;

    public function authorize(): bool
    {
        $solution = $this->route('solution');
        $solution ? Gate::authorize('update', $solution) : Gate::authorize('view', $this->route('topic'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->route('solution') ? ['sometimes', 'required'] : ['required'];

        return [
            'title' => [...$required, 'string', 'max:150'],
            'language' => [...$required, Rule::enum(CodeLanguage::class)],
            'code' => [...$required, 'string', 'max:'.self::MAX_CODE],
        ];
    }
}
