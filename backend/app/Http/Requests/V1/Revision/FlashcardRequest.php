<?php

namespace App\Http\Requests\V1\Revision;

use App\Models\Flashcard;
use App\Models\Topic;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Create (POST /flashcards) and partial update (PATCH /flashcards/{flashcard}). */
class FlashcardRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($card = $this->card()) {
            Gate::authorize('update', $card);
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
            'topic_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $topic = Topic::find($value);
                if (! $topic || Gate::denies('view', $topic)) {
                    $fail('The selected topic is invalid.');
                }
            }],
            'front' => ['required', 'string', 'max:10000'],
            'back' => ['required', 'string', 'max:10000'],
            'hint' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->card()) {
            $rules = array_map(fn (array $fieldRules) => ['sometimes', ...$fieldRules], $rules);
        }

        return $rules;
    }

    public function card(): ?Flashcard
    {
        $card = $this->route('flashcard');

        return $card instanceof Flashcard ? $card : null;
    }
}
