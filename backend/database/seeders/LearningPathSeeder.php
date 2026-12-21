<?php

namespace Database\Seeders;

use App\Enums\ContentSource;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Gives every user on this machine an editable copy of the paths in data/learning_paths.json.
 * For development. Safe to run repeatedly: a path the user already has (or deleted) is skipped by title.
 */
class LearningPathSeeder extends Seeder
{
    public function run(): void
    {
        $paths = File::json(database_path('seeders/data/learning_paths.json'), JSON_THROW_ON_ERROR);

        foreach (User::all() as $user) {
            $existing = $user->learningPaths()->withTrashed()->pluck('title')->all();

            foreach ($paths as $path) {
                if (! in_array($path['title'], $existing, true)) {
                    DB::transaction(fn () => $this->createPath($user, $path));
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createPath(User $user, array $data): void
    {
        $path = new LearningPath(Arr::except($data, 'modules'));
        $path->user_id = $user->id;
        $path->save();

        foreach ($data['modules'] as $moduleData) {
            $module = new Module(Arr::except($moduleData, 'topics'));
            $module->learning_path_id = $path->id;
            $module->save();

            foreach ($moduleData['topics'] as $topic) {
                $this->createTopic($user, $module, $topic);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createTopic(User $user, Module $module, array $data, ?int $parentId = null): void
    {
        $topic = new Topic(Arr::except($data, ['questions', 'subtopics']));
        $topic->module_id = $module->id;
        $topic->parent_id = $parentId;
        $topic->save();

        foreach ($data['questions'] ?? [] as $questionData) {
            $question = new Question(Arr::except($questionData, ['options', 'source']));
            $question->topic_id = $topic->id;
            $question->user_id = $user->id;
            $question->source = ContentSource::from($questionData['source']);
            $question->save();

            foreach ($questionData['options'] ?? [] as $option) {
                $question->options()->save(new QuestionOption($option));
            }
        }

        foreach ($data['subtopics'] ?? [] as $subtopic) {
            $this->createTopic($user, $module, $subtopic, $topic->id);
        }
    }
}
