<?php

use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->path = LearningPath::factory()->for($this->user)->create(['title' => 'Laravel']);
    $this->topic = Topic::factory()->for(Module::factory()->for($this->path))->create();
});

function savedQuiz(array $over = []): array
{
    return [
        'title' => 'Weekly Laravel check',
        'scope_type' => 'learning_path',
        'scope_id' => test()->path->id,
        'mode' => 'assessment',
        'question_count' => 10,
        'time_limit_seconds' => 600,
        'difficulty_min' => 2,
        'difficulty_max' => 4,
        'types' => ['single_choice'],
        ...$over,
    ];
}

it('creates, lists, updates and deletes saved quizzes', function () {
    $id = $this->postJson('/api/v1/quizzes', savedQuiz())->assertCreated()
        ->assertJsonPath('data.scope', ['type' => 'learning_path', 'id' => $this->path->id, 'title' => 'Laravel'])
        ->assertJsonPath('data.difficulty_min', 2)
        ->assertJsonPath('data.types', ['single_choice'])
        ->json('data.id');
    Quiz::factory()->create(); // another user's

    $this->getJson('/api/v1/quizzes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.attempts_count', 0);
    $this->patchJson("/api/v1/quizzes/{$id}", savedQuiz(['title' => 'Renamed', 'types' => null]))
        ->assertOk()->assertJsonPath('data.title', 'Renamed')->assertJsonPath('data.types', null);
    $this->deleteJson("/api/v1/quizzes/{$id}")->assertNoContent();
    $this->getJson('/api/v1/quizzes')->assertJsonCount(0, 'data');
});

it('validates the scope of a saved quiz', function () {
    $this->postJson('/api/v1/quizzes', savedQuiz(['scope_type' => 'topic', 'scope_id' => Topic::factory()->create()->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('scope_id');
    $this->postJson('/api/v1/quizzes', savedQuiz(['title' => '', 'mode' => 'exam', 'question_count' => 51]))
        ->assertUnprocessable()->assertJsonValidationErrors(['title', 'mode', 'question_count']);
});

it('starts an attempt from a saved quiz with its settings', function () {
    Question::factory()->for($this->user)->count(2)->create(['topic_id' => $this->topic->id, 'difficulty' => 3]);
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'difficulty' => 5]);
    $quiz = Quiz::factory()->for($this->user)->create([
        'title' => 'Mid-level', 'scope_type' => 'learning_path', 'scope_id' => $this->path->id,
        'mode' => 'assessment', 'time_limit_seconds' => 300, 'config' => ['difficulty_max' => 4],
    ]);

    $this->postJson('/api/v1/quiz-attempts', ['quiz_id' => $quiz->id])->assertCreated()
        ->assertJsonPath('data.quiz_id', $quiz->id)
        ->assertJsonPath('data.title', 'Mid-level')
        ->assertJsonPath('data.question_count', 2)
        ->assertJsonPath('data.mode', 'assessment');

    $this->postJson('/api/v1/quiz-attempts', ['quiz_id' => Quiz::factory()->create()->id])
        ->assertUnprocessable()->assertJsonValidationErrors('quiz_id');
});

it('hides other users\' saved quizzes', function () {
    $foreign = Quiz::factory()->create();

    $this->getJson("/api/v1/quizzes/{$foreign->id}")->assertNotFound();
    $this->patchJson("/api/v1/quizzes/{$foreign->id}", savedQuiz())->assertNotFound();
    $this->deleteJson("/api/v1/quizzes/{$foreign->id}")->assertNotFound();
});
