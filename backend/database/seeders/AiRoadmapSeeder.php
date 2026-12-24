<?php

namespace Database\Seeders;

use App\Enums\ContentSource;
use App\Enums\Level;
use App\Enums\QuestionCategory;
use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\Question;
use App\Models\Topic;
use App\Services\LearningPaths\LearningContentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The built-in AI weekend roadmap (user_id = null): one module per weekend, with two lessons, a build and a
 * milestone (180 minutes together), and questions on each of them. Safe to run repeatedly, and in production:
 * modules and topics are updated in place by position and questions by their text, so users keep their progress.
 * The first run also removes the older AI path that this one replaces from the accounts that never used it.
 */
class AiRoadmapSeeder extends Seeder
{
    public const TITLE = 'AI weekend roadmap';

    private const REPLACED_PATH = 'AI & LLM application development';

    /** Data file, name and level of each phase of four weekends. */
    private const PHASES = [
        ['phase_1_foundations', 'Foundations', Level::Beginner],
        ['phase_2_llm_apps', 'LLM applications', Level::Intermediate],
        ['phase_3_search_rag', 'Search and RAG', Level::Intermediate],
        ['phase_4_agents', 'Agents and tools', Level::Advanced],
        ['phase_5_multimodal_models', 'Images, speech and own models', Level::Advanced],
        ['phase_6_production', 'Production', Level::Advanced],
    ];

    private const HOW_TO_RUN = [
        'javascript' => 'Write and run your solution in the **Code** tab.',
        'python' => 'Choose Python in the **Code** tab, and write and run your solution there.',
        'php' => 'Write your solution in your own editor and run it with `php exercise.php`. You can save it in the **Code** tab.',
        'sql' => 'Run your query in your MySQL client. You can save it in the **Code** tab.',
    ];

    /** Tables with a user's work or history on a topic. */
    private const USER_DATA = [
        'user_topic_progress', 'notes', 'questions', 'flashcards', 'resources', 'diagrams', 'code_solutions',
        'weekly_plan_topics', 'revision_schedules', 'interview_responses', 'ai_generations',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $path = LearningPath::whereNull('user_id')->where('title', self::TITLE)->first();
            if (! $path) {
                $this->removeReplacedPaths();
                $path = new LearningPath(['title' => self::TITLE, 'position' => 2]);
            }
            $path->fill([
                'description' => '24 weekends with 3 hours each: from the basics of AI to your own application in production, with Laravel, PHP, MySQL, JavaScript and REST APIs. '
                    .'Every weekend has two lessons with exercises (45 minutes each), one build step for your project, the AI Help Desk (75 minutes), and a milestone (15 minutes). '
                    .'Do everything on Saturday, or the lessons on Saturday and the build on Sunday.',
                'level' => Level::Beginner,
            ]);
            $path->user_id = null;
            $path->save();

            $number = 0;
            foreach (self::PHASES as $index => [$file, $phase, $level]) {
                $weekends = require database_path("seeders/data/ai_roadmap/{$file}.php");
                foreach ($weekends as $i => $weekend) {
                    $number++;
                    $module = $path->modules()->updateOrCreate(['position' => $number - 1], [
                        'title' => "Weekend {$number}: {$weekend['title']}",
                        'description' => 'Phase '.($index + 1).' of '.count(self::PHASES).", {$phase}. {$weekend['goal']}",
                    ]);

                    foreach (self::topics($weekend, $number, $level, $i === array_key_last($weekends)) as $position => $data) {
                        $topic = $module->topics()->updateOrCreate(
                            ['position' => $position],
                            [...Arr::except($data, 'questions'), 'level' => $level],
                        );
                        $this->saveQuestions($topic, $data['questions']);
                    }
                }
            }
        });
    }

    /**
     * Creates or updates the questions of a topic, and removes the built-in ones that are not in the data any more.
     *
     * @param  list<array<string, mixed>>  $questions
     */
    private function saveQuestions(Topic $topic, array $questions): void
    {
        foreach ($questions as $data) {
            $question = $topic->questions()->whereNull('user_id')->where('stem', $data['stem'])->first() ?? new Question;
            $question->fill(Arr::except($data, 'options'));
            $question->topic_id = $topic->id;
            $question->user_id = null;
            $question->source = ContentSource::Seed;
            $question->save();

            // The data has the correct option first. Its place here comes from the text of the question, so it
            // differs between questions but never changes: past answers point to the options.
            $options = $data['options'] ?? [];
            foreach ($options as $index => $body) {
                $question->options()->updateOrCreate(
                    ['position' => ($index + crc32($data['stem'])) % count($options)],
                    ['body' => $body, 'is_correct' => $index === 0],
                );
            }
        }

        $topic->questions()->whereNull('user_id')->whereNotIn('stem', array_column($questions, 'stem'))->delete();
    }

    /** Soft-deletes the older AI path of every user who has not changed it or worked with it. */
    private function removeReplacedPaths(): void
    {
        foreach (LearningPath::whereNotNull('user_id')->where('title', self::REPLACED_PATH)->get() as $path) {
            $topicIds = $path->topics()->pluck('topics.id');
            $isUsed = $path->topics()->where('topics.updated_at', '>', $path->created_at->addMinute())->exists()
                || array_any(self::USER_DATA, fn (string $table) => DB::table($table)->whereIn('topic_id', $topicIds)->exists());

            if (! $isUsed) {
                app(LearningContentService::class)->deletePath($path);
            }
        }
    }

    /**
     * The four topics of a weekend.
     *
     * @param  array<string, mixed>  $weekend
     * @return list<array{title: string, estimated_minutes: int, summary: string, questions: list<array<string, mixed>>}>
     */
    private static function topics(array $weekend, int $number, Level $level, bool $endsPhase): array
    {
        $isBeginner = $level === Level::Beginner;
        $longAnswer = fn (array $question, QuestionCategory $category) => [
            'type' => QuestionType::LongAnswer,
            'category' => $category,
            'difficulty' => $isBeginner ? 3 : 4,
            'stem' => $question[0],
            'expected_answer' => $question[1],
            'explanation' => $question[2],
        ];

        $topics = [];
        foreach ($weekend['lessons'] as $lesson) {
            $exercise = $lesson['exercise'];
            $task = self::task($exercise);
            $topics[] = [
                'title' => $lesson['title'],
                'estimated_minutes' => 45,
                'summary' => self::lessonText($lesson, $task),
                'questions' => [
                    ...array_map(fn (array $question) => [
                        'type' => QuestionType::SingleChoice,
                        'category' => QuestionCategory::Concept,
                        'difficulty' => $isBeginner ? 2 : 3,
                        'stem' => $question[0],
                        'options' => $question[1],
                        'explanation' => $question[2],
                    ], $lesson['questions']),
                    [
                        'type' => QuestionType::Coding,
                        'category' => QuestionCategory::ProblemSolving,
                        'difficulty' => $exercise['difficulty'],
                        'stem' => $task,
                        'expected_answer' => self::code($exercise['language'], $exercise['solution']),
                        'explanation' => $exercise['explanation'],
                        'code_language' => $exercise['language'],
                        'starter_code' => $exercise['starter'],
                    ],
                ],
            ];
        }

        ['build' => $build, 'milestone' => $milestone] = $weekend;
        $topics[] = [
            'title' => "Build: {$build['title']}",
            'estimated_minutes' => 75,
            'summary' => self::buildText($build),
            'questions' => [$longAnswer($build['question'], QuestionCategory::Scenario)],
        ];
        $topics[] = [
            'title' => "Milestone {$number}: {$milestone['title']}",
            'estimated_minutes' => 15,
            'summary' => self::milestoneText($milestone, $number, $endsPhase),
            'questions' => [$longAnswer($milestone['question'], QuestionCategory::Interview)],
        ];

        return $topics;
    }

    /**
     * @param  array<string, mixed>  $lesson
     */
    private static function lessonText(array $lesson, string $task): string
    {
        $links = array_map(
            fn (string $title, string $url) => "[{$title}]({$url})",
            array_keys($lesson['links']),
            $lesson['links'],
        );

        return implode("\n\n", [
            'After this lesson you can:',
            self::bullets($lesson['objectives']),
            $lesson['lesson'],
            '## Exercise (20 minutes)',
            $task,
            self::HOW_TO_RUN[$lesson['exercise']['language']].' The starter code and a model answer are in the **Questions** tab. Try it alone first.',
            '## Real-world project',
            $lesson['project'],
            '## Read more',
            self::bullets($links),
        ]);
    }

    /**
     * @param  array<string, mixed>  $build
     */
    private static function buildText(array $build): string
    {
        return implode("\n\n", [
            $build['intro'],
            '## Steps (75 minutes)',
            self::numbered($build['steps']),
            '## Done when',
            self::bullets($build['done']),
            '## If you have more time',
            $build['extra'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $milestone
     */
    private static function milestoneText(array $milestone, int $number, bool $endsPhase): string
    {
        $tag = sprintf('weekend-%02d', $number);
        $steps = [
            '**Status:** set every topic that you have finished to *Completed*. The others come back in your next plan when you choose this path again.',
            "**Code:** commit and push your project. Then mark this version: `git tag {$tag}` and `git push --tags`.",
            '**Notes:** write down what you have built, what was difficult, and what you want to repeat.',
            '**Test:** take the weekly assessment on the **Weekend** page. It needs up to 30 more minutes, for example on Sunday. Your goal is 70%. Read the lesson again for every wrong answer.',
        ];
        if ($endsPhase) {
            $steps[] = '**End of the phase:** start a practice quiz for each of the last four weekends on the **Quizzes** page, and repeat the weakest one.';
        }

        return implode("\n\n", [
            'You can now:',
            self::bullets($milestone['outcomes']),
            '## Check your progress (15 minutes)',
            self::numbered($steps),
        ]);
    }

    /**
     * The task of an exercise with its examples as code that can be copied and run.
     *
     * @param  array<string, mixed>  $exercise
     */
    private static function task(array $exercise): string
    {
        [$before, $after, $comment] = match ($exercise['language']) {
            'php' => ['var_dump(', ');', '//'],
            'python' => ['print(', ')', '#'],
            default => ['console.log(', ')', '//'],
        };

        $lines = isset($exercise['setup']) ? [$exercise['setup'], ''] : [];
        foreach ($exercise['examples'] ?? [] as [$call, $expected]) {
            $lines[] = $before.$call.$after;
            $lines[] = "{$comment} {$expected}";
        }

        return $exercise['task'].($lines === [] ? '' : "\n\n".self::code($exercise['language'], rtrim(implode("\n", $lines))));
    }

    private static function code(string $language, string $code): string
    {
        return "```{$language}\n{$code}\n```";
    }

    /**
     * @param  array<int, string>  $items
     */
    private static function bullets(array $items): string
    {
        return '- '.implode("\n- ", $items);
    }

    /**
     * A numbered list. Items may contain code blocks, so their other lines are indented.
     *
     * @param  list<string>  $items
     */
    private static function numbered(array $items): string
    {
        return implode("\n", array_map(
            fn (string $item, int $i) => ($i + 1).'. '.str_replace("\n", "\n   ", $item),
            $items,
            array_keys($items),
        ));
    }
}
