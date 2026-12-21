<?php

namespace Database\Seeders;

use App\Enums\ContentSource;
use App\Enums\Level;
use App\Enums\QuestionCategory;
use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\PracticePrompt;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\VocabularyWord;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Built-in English content: vocabulary, practice prompts, and the read-only grammar and reading path with
 * its questions (user_id = null). Safe to run repeatedly, and in production: words and prompts are updated
 * in place, and the path is created once.
 */
class EnglishContentSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::load('vocabulary') as [$word, $part, $level, $domain, $ipa, $definition, $example]) {
                VocabularyWord::updateOrCreate(['word' => $word], [
                    'part_of_speech' => $part, 'cefr_level' => $level, 'domain' => $domain,
                    'ipa' => $ipa, 'definition' => $definition, 'example' => $example,
                ]);
            }

            foreach (self::load('prompts') as $kind => $prompts) {
                foreach ($prompts as [$title, $level, $body]) {
                    PracticePrompt::updateOrCreate(['kind' => $kind, 'title' => $title], ['level' => $level, 'body' => $body]);
                }
            }

            $path = self::load('path');
            if (LearningPath::whereNull('user_id')->where('title', $path['title'])->doesntExist()) {
                $this->createPath($path);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createPath(array $data): void
    {
        $path = new LearningPath([
            'title' => $data['title'], 'description' => $data['description'], 'level' => Level::Intermediate, 'position' => 1,
        ]);
        $path->user_id = null;
        $path->save();

        $modulePosition = 0;
        $questionNumber = 0;
        foreach ($data['modules'] as $moduleTitle => $topics) {
            $module = $path->modules()->create(['title' => $moduleTitle, 'position' => $modulePosition++]);

            foreach ($topics as $position => [$title, $summary, $level, $minutes, $questions]) {
                $topic = new Topic([
                    'title' => $title, 'summary' => $summary, 'level' => Level::from($level),
                    'estimated_minutes' => $minutes, 'position' => $position,
                ]);
                $topic->module_id = $module->id;
                $topic->save();

                foreach ($questions as [$stem, $options, $explanation]) {
                    $this->createQuestion($topic, $stem, $options, $explanation, $questionNumber++);
                }
            }
        }
    }

    /**
     * @param  list<string>  $options  the correct one first
     */
    private function createQuestion(Topic $topic, string $stem, array $options, string $explanation, int $number): void
    {
        $question = new Question([
            'topic_id' => $topic->id,
            'type' => QuestionType::SingleChoice,
            'category' => QuestionCategory::Communication,
            'difficulty' => $topic->level === Level::Beginner ? 2 : 3,
            'stem' => $stem,
            'explanation' => $explanation,
        ]);
        $question->user_id = null;
        $question->source = ContentSource::Seed;
        $question->save();

        // Rotate, so the correct answer is not always in the same place.
        foreach ($options as $index => $body) {
            $question->options()->save(new QuestionOption([
                'body' => $body, 'is_correct' => $index === 0, 'position' => ($index + $number) % count($options),
            ]));
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function load(string $file): array
    {
        return require database_path("seeders/data/english/{$file}.php");
    }
}
