<?php

namespace App\Http\Requests\V1\Revision;

use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Topic;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** GET /revision/queue: optional scope to a topic (with its subtopics) or a learning path. */
class QueueRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'limit' => ['integer', 'between:1,100'],
            'topic_id' => ['nullable', 'integer', 'prohibits:learning_path_id', function (string $attribute, mixed $value, Closure $fail) {
                $topic = Topic::find($value);
                if (! $topic || Gate::denies('view', $topic)) {
                    $fail('The selected topic is invalid.');
                }
            }],
            'learning_path_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                $path = LearningPath::find($value);
                if (! $path || Gate::denies('view', $path)) {
                    $fail('The selected learning path is invalid.');
                }
            }],
        ];
    }

    public function limit(): int
    {
        return $this->integer('limit', 50);
    }

    /** @return list<int>|null null = every topic */
    public function topicIds(): ?array
    {
        if ($id = $this->validated('topic_id')) {
            return Topic::where('id', $id)->orWhere('parent_id', $id)->pluck('id')->all();
        }

        if ($id = $this->validated('learning_path_id')) {
            return Topic::whereIn('module_id', Module::where('learning_path_id', $id)->select('id'))->pluck('id')->all();
        }

        return null;
    }
}
