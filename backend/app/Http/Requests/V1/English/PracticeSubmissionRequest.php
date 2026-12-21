<?php

namespace App\Http\Requests\V1\English;

use App\Enums\PracticeKind;
use App\Models\PracticePrompt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An answer to a prompt (which decides the kind), or the user's own text with a kind. */
class PracticeSubmissionRequest extends FormRequest
{
    public const MAX_TEXT = 3000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'practice_prompt_id' => ['nullable', 'integer', Rule::exists('practice_prompts', 'id')],
            'kind' => ['required_without:practice_prompt_id', Rule::enum(PracticeKind::class)],
            'response_text' => ['required', 'string', 'min:10', 'max:'.self::MAX_TEXT],
            'is_spoken' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function submission(): array
    {
        $data = $this->validated();
        if (isset($data['practice_prompt_id'])) {
            $data['kind'] = PracticePrompt::findOrFail($data['practice_prompt_id'])->kind;
        }

        return $data;
    }
}
