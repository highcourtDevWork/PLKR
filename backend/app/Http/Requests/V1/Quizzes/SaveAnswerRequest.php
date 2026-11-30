<?php

namespace App\Http\Requests\V1\Quizzes;

use Illuminate\Foundation\Http\FormRequest;

/** Choice questions send selected_option_ids, written ones answer_text. Sending an empty answer clears it. */
class SaveAnswerRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'selected_option_ids' => ['nullable', 'array', 'max:10'],
            'selected_option_ids.*' => ['integer', 'distinct'],
            'answer_text' => ['nullable', 'string', 'max:100000'],
        ];
    }

    /** @return list<int>|null */
    public function selectedOptionIds(): ?array
    {
        $ids = $this->validated('selected_option_ids');

        return is_array($ids) ? array_values(array_map('intval', $ids)) : null;
    }
}
