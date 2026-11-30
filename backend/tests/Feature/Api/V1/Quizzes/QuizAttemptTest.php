<?php

use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->path = LearningPath::factory()->for($this->user)->create();
    $this->module = Module::factory()->for($this->path)->create();
    $this->topic = Topic::factory()->for($this->module)->create();
});

function quickQuiz(array $over = []): array
{
    return ['scope_type' => 'topic', 'scope_id' => test()->topic->id, 'mode' => 'practice', 'question_count' => 10, ...$over];
}

function startAttempt(array $over = []): array
{
    return test()->postJson('/api/v1/quiz-attempts', quickQuiz($over))->assertCreated()->json('data');
}

it('starts a quick quiz with random approved questions and hides every answer', function () {
    Question::factory()->for($this->user)->count(3)->create(['topic_id' => $this->topic->id]);
    Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id, 'explanation' => 'secret explanation']);
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'status' => 'draft']);
    Question::factory()->create(['topic_id' => $this->topic->id]); // another user's

    $response = $this->postJson('/api/v1/quiz-attempts', quickQuiz())->assertCreated();

    $response->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.title', 'Quick quiz')
        ->assertJsonPath('data.question_count', 4)
        ->assertJsonPath('data.answered_count', 0)
        ->assertJsonPath('data.scope.title', $this->topic->title)
        ->assertJsonCount(4, 'data.questions')
        ->assertJsonPath('data.questions.0.result', null);

    $json = $response->getContent();
    expect($json)->not->toContain('is_correct')
        ->not->toContain('expected_answer')
        ->not->toContain('secret explanation')
        ->not->toContain('correct_option_ids');
});

it('draws from subtopics, modules and paths, and applies the filters', function () {
    $sub = Topic::factory()->for($this->module)->childOf($this->topic)->create();
    $other = Topic::factory()->for($this->module)->create();
    Question::factory()->for($this->user)->create(['topic_id' => $sub->id, 'difficulty' => 5]);
    Question::factory()->for($this->user)->open()->create(['topic_id' => $other->id, 'difficulty' => 1]);

    expect(startAttempt()['question_count'])->toBe(1); // topic + subtopic
    expect(startAttempt(['scope_type' => 'module', 'scope_id' => $this->module->id])['question_count'])->toBe(2);
    expect(startAttempt(['scope_type' => 'learning_path', 'scope_id' => $this->path->id, 'types' => ['short_answer']])['question_count'])->toBe(1);
    expect(startAttempt(['scope_type' => 'learning_path', 'scope_id' => $this->path->id, 'difficulty_min' => 3])['question_count'])->toBe(1);
});

it('rejects scopes the user cannot see and scopes without questions', function () {
    $this->postJson('/api/v1/quiz-attempts', quickQuiz(['scope_id' => Topic::factory()->create()->id]))
        ->assertUnprocessable()->assertJsonValidationErrors(['scope_id' => 'invalid']);
    $this->postJson('/api/v1/quiz-attempts', quickQuiz())
        ->assertUnprocessable()->assertJsonValidationErrors(['scope_id' => 'no approved questions']);
    $this->postJson('/api/v1/quiz-attempts', quickQuiz(['question_count' => 0, 'difficulty_min' => 4, 'difficulty_max' => 2, 'types' => ['essay']]))
        ->assertUnprocessable()->assertJsonValidationErrors(['question_count', 'difficulty_max', 'types.0']);
});

it('quizzes the built-in bank on a system path', function () {
    $system = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->system()))->create();
    Question::factory()->system()->count(2)->create(['topic_id' => $system->id]);

    expect(startAttempt(['scope_id' => $system->id])['question_count'])->toBe(2);
});

it('saves answers, grades on submit and reveals the results', function () {
    $choice = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $multi = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'type' => QuestionType::MultiChoice]);
    $open = Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id]);
    $attempt = startAttempt();

    $right = $choice->options()->where('is_correct', true)->value('id');
    $this->putJson("/api/v1/quiz-attempts/{$attempt['id']}/answers/{$choice->id}", ['selected_option_ids' => [$right]])
        ->assertOk()->assertJsonPath('data.selected_option_ids', [$right]);
    $this->putJson("/api/v1/quiz-attempts/{$attempt['id']}/answers/{$multi->id}", ['selected_option_ids' => [$multi->options()->where('is_correct', true)->value('id')]])
        ->assertOk(); // only one of the two correct options
    $this->putJson("/api/v1/quiz-attempts/{$attempt['id']}/answers/{$open->id}", ['answer_text' => 'My explanation'])->assertOk();

    $this->getJson("/api/v1/quiz-attempts/{$attempt['id']}")->assertJsonPath('data.answered_count', 3);

    $result = $this->postJson("/api/v1/quiz-attempts/{$attempt['id']}/submit")->assertOk();
    $result->assertJsonPath('data.status', 'submitted') // the written answer waits for self-grading
        ->assertJsonPath('data.correct_count', 1)
        ->assertJsonPath('data.score', 1)
        ->assertJsonPath('data.max_score', 3);

    $byId = collect($result->json('data.questions'))->keyBy('question.id');
    expect($byId[$choice->id]['result']['is_correct'])->toBeTrue()
        ->and($byId[$choice->id]['result']['correct_option_ids'])->toBe([$right])
        ->and($byId[$multi->id]['result']['is_correct'])->toBeFalse()
        ->and($byId[$open->id]['result']['score'])->toBeNull()
        ->and($byId[$open->id]['result']['expected_answer'])->toBe($open->expected_answer);

    $this->postJson("/api/v1/quiz-attempts/{$attempt['id']}/answers/{$open->id}/self-grade", ['score' => 0.5])
        ->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.score', 1.5)
        ->assertJsonPath('data.percentage', 50);
});

it('rejects options of another question and two options on single choice', function () {
    $q = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $foreignOption = Question::factory()->create()->options()->value('id');
    $attempt = startAttempt();
    $url = "/api/v1/quiz-attempts/{$attempt['id']}/answers/{$q->id}";

    $this->putJson($url, ['selected_option_ids' => [$foreignOption]])->assertUnprocessable()->assertJsonValidationErrors('selected_option_ids');
    $this->putJson($url, ['selected_option_ids' => $q->options()->pluck('id')->take(2)->all()])->assertUnprocessable();
});

it('scores unanswered questions 0 and finishes when there is nothing to self-grade', function () {
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id]);
    $attempt = startAttempt();

    $this->postJson("/api/v1/quiz-attempts/{$attempt['id']}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.score', 0);
});

it('enforces the time limit on the server (409 after expiry)', function () {
    $q = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $attempt = startAttempt(['mode' => 'assessment', 'time_limit_seconds' => 60]);
    $url = "/api/v1/quiz-attempts/{$attempt['id']}/answers/{$q->id}";
    $option = $q->options()->value('id');

    expect($attempt['expires_at'])->not->toBeNull();

    $this->travel(64)->seconds(); // within the 5 second grace period
    $this->putJson($url, ['selected_option_ids' => [$option]])->assertOk();

    $this->travel(10)->seconds();
    $this->putJson($url, ['selected_option_ids' => [$option]])->assertConflict();

    $this->getJson("/api/v1/quiz-attempts/{$attempt['id']}")
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.timed_out', true)
        ->assertJsonPath('data.submitted_at', $attempt['expires_at']);
});

it('ignores a time limit in practice mode', function () {
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);

    expect(startAttempt(['mode' => 'practice', 'time_limit_seconds' => 60])['expires_at'])->toBeNull();
});

it('accepts no answers or second submit after submitting, and self-grades only written answers', function () {
    $q = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $attempt = startAttempt();
    $base = "/api/v1/quiz-attempts/{$attempt['id']}";

    $this->postJson("{$base}/answers/{$q->id}/self-grade", ['score' => 1])->assertConflict(); // not submitted yet
    $this->postJson("{$base}/submit")->assertOk();
    $this->postJson("{$base}/submit")->assertConflict();
    $this->putJson("{$base}/answers/{$q->id}", ['selected_option_ids' => []])->assertConflict();
    $this->postJson("{$base}/answers/{$q->id}/self-grade", ['score' => 1])->assertConflict(); // a choice question
    $this->postJson("{$base}/answers/{$q->id}/self-grade", ['score' => 0.7])->assertUnprocessable();
});

it('returns 404 for questions outside the attempt and for other users\' attempts', function () {
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $attempt = startAttempt();
    $outside = Question::factory()->for($this->user)->create();

    $this->putJson("/api/v1/quiz-attempts/{$attempt['id']}/answers/{$outside->id}", ['answer_text' => 'x'])->assertNotFound();

    $this->actingAs(User::factory()->create());
    $this->getJson("/api/v1/quiz-attempts/{$attempt['id']}")->assertNotFound();
    $this->postJson("/api/v1/quiz-attempts/{$attempt['id']}/submit")->assertNotFound();
});

it('lists own attempts newest first', function () {
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $first = startAttempt();
    $this->travel(1)->minute();
    $second = startAttempt();
    $this->postJson("/api/v1/quiz-attempts/{$first['id']}/submit");

    $this->getJson('/api/v1/quiz-attempts')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second['id'])
        ->assertJsonMissingPath('data.0.questions');
    $this->getJson('/api/v1/quiz-attempts?filter[status]=graded')->assertJsonCount(1, 'data');
});
