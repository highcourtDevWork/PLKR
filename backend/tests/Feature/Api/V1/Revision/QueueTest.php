<?php

use App\Enums\QuestionStatus;
use App\Enums\ScheduleState;
use App\Models\Flashcard;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\RevisionSchedule;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 20:00:00', 'UTC'));
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->path = LearningPath::factory()->for($this->user)->create();
    $this->topic = Topic::factory()->for(Module::factory()->for($this->path))->create();
});

function queueTopic(): Topic
{
    return Topic::factory()->create(['module_id' => test()->topic->module_id]);
}

/** A due item on $topic: a flashcard by default, in the given state, due $dueHoursAgo hours ago. */
function dueItem(?Topic $topic = null, ScheduleState $state = ScheduleState::Review, float $dueHoursAgo = 1, array $extra = []): RevisionSchedule
{
    $card = Flashcard::factory()->for(test()->user)->create(['topic_id' => ($topic ?? test()->topic)->id]);
    $memory = $state === ScheduleState::New ? [] : ['stability' => 5, 'difficulty' => 5, 'last_reviewed_at' => now()->subDays(6), 'reps' => 2];

    return RevisionSchedule::factory()->for(test()->user)->forItem($card)->create([
        'state' => $state, 'due_at' => now()->subSeconds((int) ($dueHoursAgo * 3600)), ...$memory, ...$extra,
    ]);
}

function reviewNew(RevisionSchedule $schedule): void
{
    test()->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 1, 'duration_ms' => 1])->assertOk();
}

it('returns due items with content, risk and projected intervals', function () {
    $schedule = dueItem(state: ScheduleState::New);

    $this->getJson('/api/v1/revision/queue')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.schedule.id', $schedule->id)
        ->assertJsonPath('data.0.schedule.state', 'new')
        ->assertJsonPath('data.0.schedule.risk', null)
        ->assertJsonPath('data.0.topic.id', $this->topic->id)
        ->assertJsonPath('data.0.flashcard.front', $schedule->flashcard->front)
        ->assertJsonPath('data.0.flashcard.back', $schedule->flashcard->back)
        ->assertJsonPath('data.0.question', null)
        ->assertJsonPath('data.0.projections.0', ['rating' => 1, 'state' => 'learning', 'interval_seconds' => 60, 'due_at' => '2026-11-30T20:01:00Z'])
        ->assertJsonPath('data.0.projections.1.interval_seconds', 60)
        ->assertJsonPath('data.0.projections.2.interval_seconds', 600)
        ->assertJsonPath('data.0.projections.3.state', 'review')
        ->assertJsonPath('data.0.projections.3.interval_seconds', 16 * 86400) // S0(Easy) = 15.69 days
        ->assertJsonPath('meta.counts', ['due' => 0, 'new' => 1, 'total' => 1])
        ->assertJsonPath('meta.server_now', '2026-11-30T20:00:00Z');

    $review = dueItem(); // S = 5, 6 days since the last review: R = (1 + F·6/5)^-0.5 = 0.8834 → risk 0.12 (medium)
    $this->getJson('/api/v1/revision/queue')->assertJsonPath('data.0.schedule.id', $review->id)
        ->assertJsonPath('data.0.schedule.risk', 'medium')
        ->assertJsonPath('data.0.schedule.retrievability', 0.8834);
});

it('never sends the answer of a choice question, but sends the model answer of an open one', function () {
    $choice = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $open = Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id]);
    RevisionSchedule::factory()->for($this->user)->forItem($choice)->create(['due_at' => now()->subHour()]);
    RevisionSchedule::factory()->for($this->user)->forItem($open)->create();

    $response = $this->getJson('/api/v1/revision/queue')->assertOk()->assertJsonCount(2, 'data');

    $items = collect($response->json('data'))->keyBy('question.id');
    expect($items[$choice->id]['question']['options'])->toHaveCount(3)
        ->and(array_keys($items[$choice->id]['question']['options'][0]))->toBe(['id', 'body'])
        ->and($items[$choice->id]['question']['explanation'])->toBeNull()
        ->and($items[$choice->id]['question']['expected_answer'])->toBeNull()
        ->and($response->getContent())->not->toContain('is_correct')
        ->and($response->getContent())->not->toContain('correct_option_ids')
        ->and($response->getContent())->not->toContain($choice->explanation)
        ->and($items[$open->id]['question']['expected_answer'])->toBe($open->expected_answer);
});

it('leaves out items that are not due, suspended, deleted, archived or someone else\'s', function () {
    $due = dueItem();
    dueItem(dueHoursAgo: -1); // due in an hour
    dueItem(extra: ['is_suspended' => true]);
    dueItem()->flashcard->delete();
    $question = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    RevisionSchedule::factory()->for($this->user)->forItem($question)->create();
    $question->update(['status' => QuestionStatus::Archived]);
    $deletedTopic = queueTopic();
    dueItem($deletedTopic);
    $deletedTopic->delete();
    RevisionSchedule::factory()->create(['due_at' => now()->subDay()]); // another user's

    $this->getJson('/api/v1/revision/queue')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.schedule.id', $due->id)
        ->assertJsonPath('meta.counts.due', 1)
        ->assertJsonPath('meta.next_due_at', '2026-11-30T21:00:00Z');
});

it('puts learning steps first and interleaves the rest across topics', function () {
    [$a, $b, $c] = [$this->topic, queueTopic(), queueTopic()];
    $a1 = dueItem($a, dueHoursAgo: 72);
    $b1 = dueItem($b, dueHoursAgo: 60);
    $a2 = dueItem($a, dueHoursAgo: 48);
    $a3 = dueItem($a, dueHoursAgo: 24);
    $b2 = dueItem($b, dueHoursAgo: 12);
    $c1 = dueItem($c, ScheduleState::New, 0);
    $a4 = dueItem($a, ScheduleState::New, 0);
    $learning = dueItem($b, ScheduleState::Learning, 0.05);

    $ids = collect($this->getJson('/api/v1/revision/queue')->assertOk()->json('data'))->pluck('schedule.id')->all();

    // Topics in order of their most overdue item (A, B, C); within a topic reviews before new items.
    expect($ids)->toBe([$learning->id, $a1->id, $b1->id, $c1->id, $a2->id, $b2->id, $a3->id, $a4->id]);

    $this->getJson('/api/v1/revision/queue?limit=3')->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.counts', ['due' => 6, 'new' => 2, 'total' => 8]);
});

it('limits new items per local day of the user', function () {
    $this->user->update(['timezone' => 'America/New_York', 'daily_new_limit' => 2]); // UTC-5 in December
    $items = collect(range(1, 3))->map(fn () => dueItem(state: ScheduleState::New, dueHoursAgo: 0));

    // 20:00 UTC = 15:00 in New York: introduce two new items
    reviewNew($items[0]);
    reviewNew($items[1]);
    $this->getJson('/api/v1/revision/queue')->assertJsonPath('meta.counts.new', 0);

    // 03:00 UTC is a new day in UTC, but still 22:00 on the same day in New York
    $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00', 'UTC'));
    $response = $this->getJson('/api/v1/revision/queue')->assertOk()->assertJsonPath('meta.counts', ['due' => 2, 'new' => 0, 'total' => 2]);
    expect(collect($response->json('data'))->pluck('schedule.state')->unique()->all())->toBe(['learning']);

    // 05:30 UTC = 00:30 in New York: a new local day
    $this->travelTo(CarbonImmutable::parse('2026-12-01 05:30:00', 'UTC'));
    $this->getJson('/api/v1/revision/queue')->assertJsonPath('meta.counts.new', 1);
    $this->getJson('/api/v1/revision/summary')->assertExactJson(['data' => ['due_now' => 2, 'new_available' => 1]]);
});

it('limits due reviews per day but never learning steps', function () {
    $this->user->update(['daily_review_limit' => 2]);
    $done = dueItem();
    $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $done->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();
    collect(range(1, 3))->each(fn () => dueItem());
    dueItem(state: ScheduleState::Relearning, dueHoursAgo: 0.1);

    $response = $this->getJson('/api/v1/revision/queue')->assertOk()->assertJsonPath('meta.counts', ['due' => 2, 'new' => 0, 'total' => 2]);
    expect(collect($response->json('data'))->pluck('schedule.state')->all())->toBe(['relearning', 'review']);
});

it('scopes the queue to a topic (with subtopics) or a learning path', function () {
    $sub = Topic::factory()->childOf($this->topic)->create();
    $sibling = queueTopic();
    $otherPath = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
    dueItem($this->topic);
    dueItem($sub);
    dueItem($sibling);
    dueItem($otherPath);

    $this->getJson("/api/v1/revision/queue?topic_id={$this->topic->id}")->assertJsonCount(2, 'data')->assertJsonPath('meta.counts.due', 2);
    $this->getJson("/api/v1/revision/queue?learning_path_id={$this->path->id}")->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/revision/queue')->assertJsonCount(4, 'data');
});

it('validates queue parameters', function () {
    $hidden = Topic::factory()->create();

    $this->getJson("/api/v1/revision/queue?topic_id={$hidden->id}")->assertUnprocessable()->assertJsonValidationErrors('topic_id');
    $this->getJson('/api/v1/revision/queue?learning_path_id='.LearningPath::factory()->create()->id)->assertUnprocessable()->assertJsonValidationErrors('learning_path_id');
    $this->getJson("/api/v1/revision/queue?topic_id={$this->topic->id}&learning_path_id={$this->path->id}")->assertUnprocessable();
    $this->getJson('/api/v1/revision/queue?limit=500')->assertUnprocessable()->assertJsonValidationErrors('limit');
});

it('builds the queue in a fixed number of queries', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/revision/queue')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    dueItem();
    RevisionSchedule::factory()->for($this->user)->forItem(Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]))->create();
    $small = $count();

    foreach (range(1, 5) as $i) {
        dueItem(queueTopic(), $i % 2 ? ScheduleState::Review : ScheduleState::New, 0);
        dueItem(state: ScheduleState::Learning, dueHoursAgo: 0.1);
        RevisionSchedule::factory()->for($this->user)->forItem(Question::factory()->for($this->user)->open()->create(['topic_id' => queueTopic()->id]))->create();
    }

    expect($count())->toBe($small)->and($small)->toBeLessThanOrEqual(12);
});

it('uses the queue index for the due query', function () {
    // Enough rows (other users) for the optimizer to prefer the composite index.
    $others = User::factory()->count(3)->create();
    foreach ($others as $other) {
        RevisionSchedule::factory()->count(30)->for($other)->create(['due_at' => now()->subDay()]);
    }
    dueItem();
    DB::statement('ANALYZE TABLE revision_schedules');

    $query = RevisionSchedule::query()->where('user_id', $this->user->id)->where('is_suspended', false)
        ->where('due_at', '<=', now()->format('Y-m-d H:i:s'))->active()->orderBy('due_at');
    $plan = collect(DB::select('EXPLAIN FORMAT=TRADITIONAL '.$query->toSql(), $query->getBindings()))
        ->firstWhere('table', 'revision_schedules');

    expect($plan->possible_keys)->toContain('revision_schedules_user_id_is_suspended_due_at_index')
        ->and($plan->key)->toBe('revision_schedules_user_id_is_suspended_due_at_index');
});

it('summarises what is due for the sidebar badge', function () {
    $this->user->update(['daily_new_limit' => 1]);
    dueItem();
    dueItem(state: ScheduleState::Learning, dueHoursAgo: 0.1);
    dueItem(state: ScheduleState::New, dueHoursAgo: 0);
    dueItem(state: ScheduleState::New, dueHoursAgo: 0);
    dueItem(dueHoursAgo: -2);

    $this->getJson('/api/v1/revision/summary')->assertOk()->assertExactJson(['data' => ['due_now' => 2, 'new_available' => 1]]);
});

it('forecasts due items per local day for 30 days', function () {
    $this->user->update(['timezone' => 'Asia/Tokyo']); // UTC+9: now (20:00 UTC) is 2026-12-01 05:00 local
    dueItem(dueHoursAgo: 48); // overdue → today
    dueItem(extra: ['due_at' => '2026-12-01 14:00:00']); // 23:00 local → today
    dueItem(extra: ['due_at' => '2026-12-01 15:30:00']); // 00:30 local on Dec 2 → tomorrow
    dueItem(extra: ['due_at' => '2026-12-30 14:59:59']); // last second of the 30th day
    dueItem(extra: ['due_at' => '2026-12-30 15:00:00']); // day 31: left out
    dueItem(state: ScheduleState::New, dueHoursAgo: 0); // new items aren't forecast
    dueItem(extra: ['is_suspended' => true]);

    $response = $this->getJson('/api/v1/revision/forecast')->assertOk()
        ->assertJsonCount(30, 'data')
        ->assertJsonPath('data.0', ['date' => '2026-12-01', 'due' => 2])
        ->assertJsonPath('data.1', ['date' => '2026-12-02', 'due' => 1])
        ->assertJsonPath('data.29', ['date' => '2026-12-30', 'due' => 1])
        ->assertJsonPath('meta.timezone', 'Asia/Tokyo');

    expect(collect($response->json('data'))->sum('due'))->toBe(4);
});
