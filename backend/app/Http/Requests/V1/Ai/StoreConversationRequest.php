<?php

namespace App\Http\Requests\V1\Ai;

use App\Enums\AiPurpose;
use App\Models\Note;
use App\Models\Topic;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** POST /ai/conversations. The optional context is a topic the user can see or one of their notes. */
class StoreConversationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'purpose' => ['required', Rule::enum(AiPurpose::class)],
            'title' => ['nullable', 'string', 'max:200'],
            'context_type' => ['nullable', 'required_with:context_id', Rule::in(['topic', 'note'])],
            'context_id' => ['nullable', 'required_with:context_type', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $context = match ($this->input('context_type')) {
                    'topic' => Topic::find($value),
                    'note' => Note::find($value),
                    default => null,
                };
                if (! $context || Gate::denies('view', $context)) {
                    $fail('The selected context is invalid.');
                }
            }],
        ];
    }
}
