<?php

namespace App\Http\Resources\V1\Questions;

use App\Http\Resources\V1\Notes\TagResource;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The full question, including which options are correct. For the question bank only:
 * quizzes use their own resource that hides answers until the attempt is submitted.
 *
 * @mixin Question
 */
class QuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $topic = $this->relationLoaded('topic') ? $this->topic : null;
        $path = $topic?->relationLoaded('module') && $topic->module->relationLoaded('learningPath') ? $topic->module->learningPath : null;

        return [
            'id' => $this->id,
            'topic_id' => $this->topic_id,
            'topic' => $this->when($this->relationLoaded('topic'), fn () => $topic ? ['id' => $topic->id, 'title' => $topic->title] : null),
            'learning_path' => $this->when($path !== null, fn () => ['id' => $path->id, 'title' => $path->title]),
            'type' => $this->type,
            'category' => $this->category,
            'difficulty' => $this->difficulty,
            'stem' => $this->stem,
            'expected_answer' => $this->expected_answer,
            'explanation' => $this->explanation,
            'references' => $this->references ?? [],
            'code_language' => $this->code_language,
            'starter_code' => $this->starter_code,
            'status' => $this->status,
            'source' => $this->source,
            'ai_generation_id' => $this->ai_generation_id,
            'is_system' => $this->isSystem(),
            'can_edit' => $this->isOwnedBy($request->user()),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn (QuestionOption $o) => [
                'id' => $o->id,
                'body' => $o->body,
                'is_correct' => $o->is_correct,
                'explanation' => $o->explanation,
                'position' => $o->position,
            ])),
            'options_count' => $this->whenCounted('options'),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
