<?php

namespace App\Http\Requests\V1\Revision;

use App\Enums\Rating;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /revision/reviews. The schedule is looked up (and 404'd) by the controller.
 * `answer` (option ids) is only for choice questions; the service checks it against the question.
 */
class ReviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'schedule_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', Rule::enum(Rating::class)],
            'duration_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
            'answer' => ['nullable', 'array', 'max:10'],
            'answer.*' => ['integer', 'distinct'],
        ];
    }

    public function rating(): Rating
    {
        return Rating::from($this->integer('rating'));
    }

    /** @return list<int>|null */
    public function answer(): ?array
    {
        $answer = $this->validated('answer');

        return is_array($answer) ? array_values(array_map('intval', $answer)) : null;
    }
}
