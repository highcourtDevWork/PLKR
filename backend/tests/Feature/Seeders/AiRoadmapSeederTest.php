<?php

use App\Enums\TopicStatus;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicProgress;
use Carbon\CarbonImmutable;
use Database\Seeders\AiRoadmapSeeder;

function roadmap(): LearningPath
{
    return LearningPath::whereNull('user_id')->where('title', AiRoadmapSeeder::TITLE)->sole();
}

/** A user's copy of the AI path that the roadmap replaces, with one topic. */
function olderAiPath(): Topic
{
    $path = LearningPath::factory()->for(User::factory())->create(['title' => 'AI & LLM application development']);

    return Topic::factory()->for(Module::factory()->for($path))->create();
}

it('creates 24 weekends of three hours with a lesson plan and questions on every topic', function () {
    $this->seed(AiRoadmapSeeder::class);

    $modules = roadmap()->modules()->with('topics.questions.options')->get();
    expect($modules)->toHaveCount(24);

    foreach ($modules as $i => $module) {
        $number = $i + 1;
        [$first, $second, $build, $milestone] = $module->topics;
        expect($module->title)->toStartWith("Weekend {$number}: ")
            ->and($module->topics)->toHaveCount(4)
            ->and($module->topics->sum('estimated_minutes'))->toBe(180)
            ->and($build->title)->toStartWith('Build: ')
            ->and($milestone->title)->toStartWith("Milestone {$number}: ")
            ->and($build->questions->merge($milestone->questions)->pluck('type.value')->all())->toBe(['long_answer', 'long_answer']);

        foreach ([$first, $second] as $lesson) {
            expect($lesson->summary)->toContain('After this lesson you can:', '## Exercise', '## Real-world project', '## Read more')
                ->and($lesson->questions->countBy('type.value')->all())->toBe(['single_choice' => 4, 'coding' => 1]);
        }
    }

    $topics = $modules->flatMap->topics;
    $questions = $topics->flatMap->questions;
    [$choice, $open] = $questions->partition('type.value', 'single_choice');
    expect($topics->max(fn (Topic $t) => mb_strlen($t->summary)))->toBeLessThan(5000)
        ->and($questions)->toHaveCount(288)
        ->and($questions->whereNotNull('user_id'))->toBeEmpty()
        ->and($choice->every(fn (Question $q) => $q->options->count() === 4 && $q->options->where('is_correct', true)->count() === 1))->toBeTrue()
        ->and($choice->map(fn (Question $q) => $q->options->firstWhere('is_correct', true)->position)->unique()->sort()->values()->all())->toBe([0, 1, 2, 3])
        ->and($open->every(fn (Question $q) => filled($q->expected_answer) && filled($q->explanation)))->toBeTrue();
});

it('updates the content in place when it runs again', function () {
    $this->seed(AiRoadmapSeeder::class);
    $topic = roadmap()->modules()->first()->topics()->first();
    $user = User::factory()->create();
    UserTopicProgress::create(['user_id' => $user->id, 'topic_id' => $topic->id, 'status' => TopicStatus::Completed]);
    $own = Question::factory()->for($user)->create(['topic_id' => $topic->id]);
    $before = [Module::count(), Topic::count(), Question::count()];
    $options = QuestionOption::pluck('body', 'id');

    // As if an older version of the content was seeded: another title, and a question that was removed later.
    $title = $topic->title;
    $topic->update(['title' => 'Old title']);
    $old = Question::factory()->create(['topic_id' => $topic->id, 'user_id' => null]);

    $this->seed(AiRoadmapSeeder::class);

    expect($topic->refresh()->title)->toBe($title)
        ->and($topic->progress()->count())->toBe(1)
        ->and($old->refresh()->trashed())->toBeTrue()
        ->and($own->refresh()->trashed())->toBeFalse()
        ->and([Module::count(), Topic::count(), Question::count()])->toBe($before)
        ->and(QuestionOption::where('question_id', '!=', $old->id)->pluck('body', 'id')->all())->toBe($options->all());
});

it('replaces the older AI path only where it was never used, and only once', function () {
    $unused = olderAiPath();
    $studied = olderAiPath();
    UserTopicProgress::create(['user_id' => $studied->module->learningPath->user_id, 'topic_id' => $studied->id, 'status' => TopicStatus::InProgress]);
    $edited = olderAiPath();
    $this->travel(1)->hours();
    $edited->update(['summary' => 'My own summary']);

    $this->seed(AiRoadmapSeeder::class);

    expect($unused->refresh()->trashed())->toBeTrue()
        ->and($unused->module()->withTrashed()->sole()->learningPath()->withTrashed()->sole()->trashed())->toBeTrue()
        ->and($studied->refresh()->trashed())->toBeFalse()
        ->and($edited->refresh()->trashed())->toBeFalse();

    $later = olderAiPath();
    $this->seed(AiRoadmapSeeder::class);
    expect($later->refresh()->trashed())->toBeFalse();
});

it('fills the three hours of a week with exactly one weekend', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-26 09:00', 'UTC')); // a Saturday
    $this->seed(AiRoadmapSeeder::class);
    $this->actingAs(User::factory()->create(['timezone' => 'UTC']));
    $weekends = roadmap()->modules()->with('topics')->get()->map(fn (Module $m) => $m->topics->pluck('id')->all());
    $plan = fn () => collect($this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => [roadmap()->id]])->assertCreated()->json('data.topics'))->pluck('topic_id')->all();

    expect($plan())->toBe($weekends[0]);

    // The next week starts with the unfinished build and milestone, then goes on with the lessons.
    foreach (array_slice($weekends[0], 0, 2) as $id) {
        $this->putJson("/api/v1/topics/{$id}/progress", ['status' => 'completed'])->assertOk();
    }
    $this->travel(7)->days();
    expect($plan())->toBe([...array_slice($weekends[0], 2), ...array_slice($weekends[1], 0, 2)]);
});
