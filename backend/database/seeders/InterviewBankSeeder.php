<?php

namespace Database\Seeders;

use App\Enums\ContentSource;
use App\Enums\Level;
use App\Enums\QuestionCategory;
use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds the DSA and system design interview questions (and the topics they need) to the paths each user
 * already has. Runs after LearningPathSeeder. Safe to run repeatedly: topics are matched by title and
 * questions by topic and stem, including deleted ones, so nothing is duplicated or brought back.
 */
class InterviewBankSeeder extends Seeder
{
    private const BANK = [
        'DSA interview preparation' => ['dsa_arrays', 'dsa_structures', 'dsa_graphs_dp'],
        'System design' => ['system_design'],
    ];

    public function run(): void
    {
        foreach (LearningPath::whereNotNull('user_id')->whereIn('title', array_keys(self::BANK))->with('user')->get() as $path) {
            DB::transaction(function () use ($path) {
                $this->addTopics($path);
                $this->addQuestions($path);
            });
        }
    }

    private function addTopics(LearningPath $path): void
    {
        $definitions = self::load('topics')[$path->title] ?? [];
        $existing = $this->topics($path);

        foreach ($definitions as $definition) {
            if ($existing->has($definition['title'])) {
                continue;
            }

            $module = $path->modules()->withTrashed()->firstOrCreate(
                ['title' => $definition['module']],
                ['position' => $path->modules()->max('position') + 1],
            );
            $parent = isset($definition['parent']) ? $existing->get($definition['parent']) : null;
            if ($module->trashed() || $parent?->trashed()) {
                continue;
            }

            $topic = new Topic([
                'title' => $definition['title'],
                'summary' => $definition['summary'],
                'level' => Level::from($definition['level']),
                'estimated_minutes' => $definition['minutes'],
                'position' => ($module->topics()->where('parent_id', $parent?->id)->max('position') ?? -1) + 1,
            ]);
            $topic->module_id = $parent->module_id ?? $module->id;
            $topic->parent_id = $parent?->id;
            $topic->save();
        }
    }

    private function addQuestions(LearningPath $path): void
    {
        /** @var User $user */
        $user = $path->user;
        $topics = $this->topics($path);
        $known = Question::withTrashed()->where('user_id', $user->id)->whereIn('topic_id', $topics->pluck('id'))
            ->get(['topic_id', 'stem'])->mapWithKeys(fn (Question $q) => [$q->topic_id.'|'.$q->stem => true]);

        foreach (self::BANK[$path->title] as $file) {
            foreach (self::load($file) as $data) {
                $topic = $topics->get($data['topic']);
                if (! $topic || $topic->trashed() || $known->has($topic->id.'|'.$data['stem'])) {
                    continue;
                }

                $question = new Question(self::attributes($data));
                $question->topic_id = $topic->id;
                $question->user_id = $user->id;
                $question->source = ContentSource::Seed;
                $question->save();

                foreach ($data['options'] ?? [] as $position => [$body, $correct]) {
                    $question->options()->save(new QuestionOption(['body' => $body, 'is_correct' => $correct, 'position' => $position]));
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function attributes(array $data): array
    {
        $isCoding = isset($data['code']);

        return [
            'type' => match (true) {
                isset($data['options']) => QuestionType::SingleChoice,
                $isCoding => QuestionType::Coding,
                default => QuestionType::LongAnswer,
            },
            'category' => $isCoding ? QuestionCategory::ProblemSolving : QuestionCategory::Interview,
            'difficulty' => $data['difficulty'],
            'stem' => $data['stem'],
            'expected_answer' => $isCoding ? "{$data['approach']}\n\n```javascript\n{$data['code']}\n```" : ($data['expected'] ?? null),
            'explanation' => $data['explanation'],
            'code_language' => isset($data['starter']) ? 'javascript' : null,
            'starter_code' => $data['starter'] ?? null,
        ];
    }

    /**
     * @return Collection<string, Topic>
     */
    private function topics(LearningPath $path): Collection
    {
        // Titles can repeat within a path; the first live one wins.
        return Topic::withTrashed()->whereIn('module_id', $path->modules()->withTrashed()->select('id'))
            ->orderByRaw('deleted_at IS NULL DESC')->orderBy('id')->get()
            ->unique('title')->keyBy('title');
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function load(string $file): array
    {
        return require database_path("seeders/data/interview_bank/{$file}.php");
    }
}
