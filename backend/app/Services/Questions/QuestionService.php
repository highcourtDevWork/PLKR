<?php

namespace App\Services\Questions;

use App\Enums\ContentSource;
use App\Enums\QuestionType;
use App\Models\AiGeneration;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\RevisionSchedule;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Writes a question, its options and its tags together. */
class QuestionService
{
    /**
     * @param  array<string, mixed>  $data  validated QuestionRequest data (or validated AI output)
     */
    public function create(User $user, array $data, ContentSource $source = ContentSource::Manual, ?AiGeneration $generation = null): Question
    {
        return DB::transaction(function () use ($user, $data, $source, $generation) {
            $question = new Question(Arr::except($data, ['options', 'tag_ids']));
            $question->user_id = $user->id;
            $question->source = $source;
            $question->ai_generation_id = $generation?->id;
            $this->clearFieldsTheTypeDoesNotUse($question);
            $question->save();

            $this->replaceOptions($question, $question->type->hasOptions() ? $data['options'] ?? [] : []);
            $question->tags()->sync($data['tag_ids'] ?? []);

            return $this->loadForResponse($question);
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated QuestionRequest data (partial)
     */
    public function update(Question $question, array $data): Question
    {
        return DB::transaction(function () use ($question, $data) {
            $question->fill(Arr::except($data, ['options', 'tag_ids']));
            $this->clearFieldsTheTypeDoesNotUse($question);
            $topicChanged = $question->isDirty('topic_id');
            $question->save();

            if ($topicChanged) {
                // Keep the denormalized topic of revision schedules in sync.
                RevisionSchedule::where('question_id', $question->id)->update(['topic_id' => $question->topic_id]);
            }

            if (! $question->type->hasOptions()) {
                $this->replaceOptions($question, []);
            } elseif (array_key_exists('options', $data)) {
                $this->replaceOptions($question, $data['options']);
            }

            if (array_key_exists('tag_ids', $data)) {
                $question->tags()->sync($data['tag_ids']);
                $question->touch();
            }

            return $this->loadForResponse($question);
        });
    }

    public function loadForResponse(Question $question): Question
    {
        return $question->load(['options', 'tags', 'topic.module.learningPath']);
    }

    /**
     * @param  array<array-key, array{body: string, is_correct: bool|string|int, explanation?: string|null}>  $options  request keys may not be sequential
     */
    private function replaceOptions(Question $question, array $options): void
    {
        $question->options()->delete();

        foreach (array_values($options) as $position => $option) {
            $question->options()->save(new QuestionOption([
                'body' => $option['body'],
                'is_correct' => filter_var($option['is_correct'], FILTER_VALIDATE_BOOLEAN),
                'explanation' => $option['explanation'] ?? null,
                'position' => $position,
            ]));
        }
    }

    private function clearFieldsTheTypeDoesNotUse(Question $question): void
    {
        if ($question->type !== QuestionType::Coding) {
            $question->code_language = null;
            $question->starter_code = null;
        }
    }
}
