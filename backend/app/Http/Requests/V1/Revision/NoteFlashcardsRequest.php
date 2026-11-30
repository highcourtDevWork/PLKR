<?php

namespace App\Http\Requests\V1\Revision;

use App\Models\Note;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** POST /notes/{note}/flashcards: up to 50 cards written from one of your notes. */
class NoteFlashcardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('note');
        if ($note instanceof Note) {
            Gate::authorize('update', $note);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cards' => ['required', 'array', 'min:1', 'max:50'],
            'cards.*' => ['array:front,back,hint'],
            'cards.*.front' => ['required', 'string', 'max:10000'],
            'cards.*.back' => ['required', 'string', 'max:10000'],
            'cards.*.hint' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<array{front: string, back: string, hint?: string|null}>
     */
    public function cards(): array
    {
        return array_values($this->validated('cards'));
    }
}
