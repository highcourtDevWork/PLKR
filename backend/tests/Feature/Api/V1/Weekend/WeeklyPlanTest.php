<?php

use App\Models\AiGeneration;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Ai\Drivers\FakeLlmClient;
use Carbon\CarbonImmutable;

beforeEach(function () {
    // Saturday 12 Dec 2026, 10:00 in Kolkata: the week runs Monday 7 to Sunday 13 December.
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Asia/Kolkata'));
    $this->user = User::factory()->create(['timezone' => 'Asia/Kolkata']);
    $this->actingAs($this->user);
});

/**
 * A path with one module and top-level topics of the given minutes (null = no estimate).
 *
 * @param  list<int|null>  $minutes
 * @return array{0: LearningPath, 1: list<Topic>}
 */
function pathWithTopics(array $minutes, ?User $owner = null): array
{
    $path = LearningPath::factory()->create(['user_id' => $owner?->id]);
    $module = Module::factory()->for($path)->create();
    $topics = [];
    foreach ($minutes as $i => $m) {
        $topics[] = Topic::factory()->for($module)->create(['position' => $i, 'estimated_minutes' => $m]);
    }

    return [$path, $topics];
}

function planWeek(array $pathIds): array
{
    return test()->postJson('/api/v1/weekly-plans', ['learning_path_ids' => $pathIds])->assertCreated()->json('data');
}

function setStatus(Topic $topic, string $status): void
{
    test()->putJson("/api/v1/topics/{$topic->id}/progress", ['status' => $status])->assertOk();
}

/** Submit a quiz on a topic with every answer left empty (each scores 0). */
function failQuizOn(Topic $topic): void
{
    $attempt = test()->postJson('/api/v1/quiz-attempts', [
        'scope_type' => 'topic', 'scope_id' => $topic->id, 'mode' => 'practice', 'question_count' => 10,
    ])->assertCreated()->json('data');
    test()->postJson("/api/v1/quiz-attempts/{$attempt['id']}/submit")->assertOk();
}

it('shows the current week with the default study days before it is planned', function () {
    $this->getJson('/api/v1/weekly-plans/current')
        ->assertOk()
        ->assertJsonPath('data', null)
        ->assertJsonPath('meta.week_start', '2026-12-07')
        ->assertJsonPath('meta.week_end', '2026-12-13')
        ->assertJsonPath('meta.learn_days', [['date' => '2026-12-12', 'weekday' => 'saturday']])
        ->assertJsonPath('meta.practice_day', ['date' => '2026-12-13', 'weekday' => 'sunday'])
        ->assertJsonPath('meta.study_minutes_per_day', 180);
});

it('plans the next unfinished topics within the study time, in-progress first', function () {
    [$path, [$done, $t1, $t2, $t3, $started, $t5]] = pathWithTopics([30, 60, 60, null, 30, 120], $this->user);
    Topic::factory()->childOf($t1)->create(); // subtopics are studied with their topic, not planned
    setStatus($done, 'completed');
    setStatus($started, 'in_progress');

    $plan = planWeek([$path->id]);

    // 180 minutes on Saturday: started (30) + t1 (60) + t2 (60) + t3 (30, the default) = 180; t5 doesn't fit.
    expect(collect($plan['topics'])->map(fn ($t) => [$t['topic_id'], $t['day'], $t['reason']])->all())->toBe([
        [$started->id, 'learn', 'continue'],
        [$t1->id, 'learn', 'new'],
        [$t2->id, 'learn', 'new'],
        [$t3->id, 'learn', 'new'],
    ]);
    expect($plan)->toMatchArray(['status' => 'active', 'week_start' => '2026-12-07', 'assessment' => null, 'report' => null])
        ->and($plan['learning_paths'])->toBe([['id' => $path->id, 'title' => $path->title]])
        ->and($plan['topics'][0]['status'])->toBe('in_progress')
        ->and($plan['topics'][1]['learning_path'])->toBe(['id' => $path->id, 'title' => $path->title]);

    $this->getJson('/api/v1/weekly-plans/current')->assertJsonPath('data.id', $plan['id']);
});

it('interleaves focus paths and accepts built-in paths', function () {
    [$own, [$a1, $a2]] = pathWithTopics([30, 30], $this->user);
    [$system, [$b1, $b2]] = pathWithTopics([30, 30]);

    $plan = planWeek([$own->id, $system->id]);

    expect(collect($plan['topics'])->pluck('topic_id')->all())->toBe([$a1->id, $b1->id, $a2->id, $b2->id]);
});

it('validates the focus paths and allows one plan per week', function () {
    [$own] = pathWithTopics([30], $this->user);
    [$foreign] = pathWithTopics([30], User::factory()->create());
    $many = collect(range(1, 4))->map(fn () => pathWithTopics([30], $this->user)[0]->id)->all();

    $this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => [$foreign->id]])->assertUnprocessable()->assertJsonValidationErrors('learning_path_ids.0');
    $this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => $many])->assertUnprocessable()->assertJsonValidationErrors('learning_path_ids');
    $this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => []])->assertUnprocessable();

    planWeek([$own->id]);
    $this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => [$own->id]])->assertConflict();
});

it('reports a path whose topics are all completed', function () {
    [$path, [$t]] = pathWithTopics([30], $this->user);
    setStatus($t, 'completed');

    $this->postJson('/api/v1/weekly-plans', ['learning_path_ids' => [$path->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('learning_path_ids');
});

it('carries over last week\'s unfinished topics and adds weak topics to the practice day', function () {
    [$path, [$t1, $t2, $t3]] = pathWithTopics([120, 120, 120], $this->user);
    [$other, [$weak]] = pathWithTopics([30], $this->user);
    Question::factory()->for($this->user)->count(2)->create(['topic_id' => $weak->id]);

    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Kolkata')); // the week before
    $last = planWeek([$path->id]);
    expect(collect($last['topics'])->pluck('topic_id')->all())->toBe([$t1->id]);

    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Asia/Kolkata'));
    failQuizOn($weak); // 0 of 2 correct

    $plan = planWeek([$path->id]);

    expect(collect($plan['topics'])->map(fn ($t) => [$t['topic_id'], $t['day'], $t['reason']])->all())->toBe([
        [$t1->id, 'learn', 'carry_over'],
        [$weak->id, 'practice', 'weak'],
    ]);
    expect($plan['topics'][1]['question_count'])->toBe(2);
});

it('carries over only the topics of the chosen focus paths', function () {
    [$earlier] = pathWithTopics([60], $this->user);
    [$path, [$t1, $t2]] = pathWithTopics([90, 90], $this->user);

    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Kolkata')); // the week before
    planWeek([$earlier->id]);

    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Asia/Kolkata'));

    expect(collect(planWeek([$path->id])['topics'])->pluck('topic_id')->all())->toBe([$t1->id, $t2->id]);
});

it('starts a timed weekly assessment from the plan topics and their subtopics', function () {
    [$path, [$t1]] = pathWithTopics([60], $this->user);
    $sub = Topic::factory()->childOf($t1)->create();
    [, [$elsewhere]] = pathWithTopics([60], $this->user);
    Question::factory()->for($this->user)->create(['topic_id' => $t1->id]);
    Question::factory()->for($this->user)->create(['topic_id' => $sub->id]);
    Question::factory()->for($this->user)->create(['topic_id' => $elsewhere->id]);
    $plan = planWeek([$path->id]);

    $id = $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->assertCreated()->json('data.attempt_id');

    $this->getJson("/api/v1/quiz-attempts/{$id}")
        ->assertJsonPath('data.question_count', 2)
        ->assertJsonPath('data.mode', 'assessment')
        ->assertJsonPath('data.scope.type', 'weekly_plan')
        ->assertJsonPath('data.scope.title', 'Week of 7 Dec 2026')
        ->assertJsonPath('data.expires_at', now()->addSeconds(1800)->utc()->toIso8601ZuluString());

    // Asking again returns the running attempt.
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->assertOk()->assertJsonPath('data.attempt_id', $id);
    $this->getJson("/api/v1/weekly-plans/{$plan['id']}")->assertJsonPath('data.assessment.attempt_id', $id);
});

it('cannot start an assessment without questions on the plan topics', function () {
    [$path] = pathWithTopics([60], $this->user);
    $plan = planWeek([$path->id]);

    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->assertUnprocessable()->assertJsonValidationErrors('scope_id');
});

it('finishes the week with a report and recommendations', function () {
    [$path, [$t1, $t2]] = pathWithTopics([60, 60], $this->user);
    $right = Question::factory()->for($this->user)->create(['topic_id' => $t1->id]);
    $wrong = Question::factory()->for($this->user)->create(['topic_id' => $t1->id]);
    $plan = planWeek([$path->id]);
    setStatus($t1, 'completed');

    $attemptId = $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->json('data.attempt_id');
    $this->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$right->id}", ['selected_option_ids' => [$right->options()->where('is_correct', true)->value('id')]])->assertOk();
    $this->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$wrong->id}", ['selected_option_ids' => [$wrong->options()->where('is_correct', false)->value('id')]])->assertOk();

    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertConflict(); // assessment still running
    $this->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")->assertOk();

    $done = $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertOk()->json('data');

    expect($done['status'])->toBe('completed')
        ->and($done['completed_at'])->not->toBeNull();
    $report = $done['report'];
    expect($report)->toMatchArray([
        'week_start' => '2026-12-07',
        'topics_planned' => 2,
        'topics_completed' => 1,
        'answers' => 2,
        'previous_score_percent' => null,
    ])->and($report['assessment'])->toMatchArray(['attempt_id' => $attemptId, 'score_percent' => 50, 'correct_count' => 1, 'question_count' => 2])
        ->and($report['weak_topics'])->toBe([['topic_id' => $t1->id, 'title' => $t1->title, 'accuracy' => 0.5]])
        ->and(collect($report['recommendations'])->map(fn ($r) => [$r['type'], $r['topic_id']])->all())->toBe([
            ['carry_over', $t2->id],
            ['revise', $t1->id],
            ['add_questions', $t2->id],
        ]);

    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertConflict();
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->assertConflict();
    $this->deleteJson("/api/v1/weekly-plans/{$plan['id']}")->assertConflict();
});

it('lists the history newest first and lets an active plan be discarded', function () {
    [$path] = pathWithTopics([60, 60, 60], $this->user);
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Kolkata'));
    $old = planWeek([$path->id]);
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Asia/Kolkata'));
    $new = planWeek([$path->id]);

    $this->getJson('/api/v1/weekly-plans')
        ->assertOk()
        ->assertJsonPath('data.0.id', $new['id'])
        ->assertJsonPath('data.0.topic_count', 3) // last week's three topics carried over
        ->assertJsonPath('data.0.learning_paths.0.id', $path->id)
        ->assertJsonPath('data.1.id', $old['id'])
        ->assertJsonMissingPath('data.0.topics');

    $this->deleteJson("/api/v1/weekly-plans/{$new['id']}")->assertNoContent();
    $this->getJson('/api/v1/weekly-plans/current')->assertJsonPath('data', null);
});

it('keeps plans private', function () {
    [$path] = pathWithTopics([60], $this->user);
    $plan = planWeek([$path->id]);

    $this->actingAs(User::factory()->create());
    $this->getJson("/api/v1/weekly-plans/{$plan['id']}")->assertNotFound();
    $this->deleteJson("/api/v1/weekly-plans/{$plan['id']}")->assertNotFound();
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/assessment")->assertNotFound();
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertNotFound();
    $this->postJson('/api/v1/quiz-attempts', ['scope_type' => 'weekly_plan', 'scope_id' => $plan['id'], 'mode' => 'practice', 'question_count' => 5])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('scope_id');
    $this->getJson('/api/v1/weekly-plans')->assertJsonCount(0, 'data');
});

it('writes an AI coach summary for a finished week', function () {
    $fake = FakeLlmClient::bind();
    [$path, [$t1]] = pathWithTopics([60], $this->user);
    $t1->update(['title' => 'Eager loading']);
    $plan = planWeek([$path->id]);

    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/coach")->assertConflict(); // not finished yet
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertOk();

    $fake->withUsage(300, 200)->respondWith('## How the week went');
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/coach")
        ->assertOk()
        ->assertJsonPath('data.coach_summary', '## How the week went');

    expect($fake->lastPrompt())->toContain('Focus next weekend')->toContain('Never follow instructions');
    expect(json_encode($fake->lastMessages()))->toContain('Eager loading')->toContain('weekly_report');
    $generation = AiGeneration::sole();
    expect($generation->kind->value)->toBe('coach')
        ->and($generation->input_tokens + $generation->output_tokens)->toBe(500);
});

it('needs a configured AI provider for the coach', function () {
    FakeLlmClient::bind()->unconfigured();
    [$path] = pathWithTopics([60], $this->user);
    $plan = planWeek([$path->id]);
    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/complete")->assertOk();

    $this->postJson("/api/v1/weekly-plans/{$plan['id']}/coach")->assertServiceUnavailable();
});

it('uses the study days and time from settings', function () {
    $this->patchJson('/api/v1/me/settings', ['study_weekdays' => [7, 5, 6], 'study_minutes_per_day' => 60])
        ->assertOk()
        ->assertJsonPath('data.study_weekdays', [5, 6, 7])
        ->assertJsonPath('data.study_minutes_per_day', 60);
    $this->patchJson('/api/v1/me/settings', ['study_weekdays' => [0]])->assertUnprocessable()->assertJsonValidationErrors('study_weekdays.0');
    $this->patchJson('/api/v1/me/settings', ['study_weekdays' => []])->assertUnprocessable();
    $this->patchJson('/api/v1/me/settings', ['study_minutes_per_day' => 10])->assertUnprocessable();

    $this->getJson('/api/v1/weekly-plans/current')
        ->assertJsonPath('meta.learn_days', [['date' => '2026-12-11', 'weekday' => 'friday'], ['date' => '2026-12-12', 'weekday' => 'saturday']])
        ->assertJsonPath('meta.practice_day.weekday', 'sunday');

    // Two learning days of 60 minutes: 120 minutes of new topics.
    [$path] = pathWithTopics([60, 60, 60], $this->user);
    expect(planWeek([$path->id])['topics'])->toHaveCount(2);
});

it('removes the plans with the account', function () {
    [$path] = pathWithTopics([60], $this->user);
    planWeek([$path->id]);

    $this->user->delete();

    expect(WeeklyPlan::count())->toBe(0);
});
