<?php

namespace App\Http\Requests\V1\Interviews;

use App\Enums\CodeLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The answer to the current interviewer prompt: text, and for coding prompts code with its complexity. */
class AnswerInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('session'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answer_text' => ['nullable', 'string', 'max:10000', 'required_without:code'],
            'code' => ['nullable', 'string', 'max:50000'],
            'code_language' => ['nullable', 'required_with:code', Rule::enum(CodeLanguage::class)],
            'time_complexity' => ['nullable', 'string', 'max:64'],
            'space_complexity' => ['nullable', 'string', 'max:64'],
        ];
    }
}
