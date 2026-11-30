<?php

namespace App\Http\Requests\V1\Ai;

use App\Enums\ExplainLevel;
use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** POST /ai/explain: a topic and/or a piece of text, at a level. */
class ExplainRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'topic_id' => ['nullable', 'integer', 'required_without:text'],
            'text' => ['nullable', 'string', 'max:5000', 'required_without:topic_id'],
            'level' => ['required', Rule::enum(ExplainLevel::class)],
            'save_as_note' => ['boolean'],
        ];
    }

    /** The topic to explain. A topic the user can't see (or that doesn't exist) is a 404. */
    public function topic(): ?Topic
    {
        if (! $this->filled('topic_id')) {
            return null;
        }

        $topic = Topic::findOrFail($this->integer('topic_id'));
        Gate::authorize('view', $topic);

        return $topic;
    }

    public function level(): ExplainLevel
    {
        return ExplainLevel::from($this->string('level')->toString());
    }
}
