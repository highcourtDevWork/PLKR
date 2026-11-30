<?php

use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
});

function pendingQuestion(array $over = []): Question
{
    return Question::factory()->for(test()->user)->create(['topic_id' => test()->topic->id, 'status' => 'pending_review', ...$over]);
}

it('approves and rejects pending questions in one request', function () {
    [$a, $b, $c] = [pendingQuestion(), pendingQuestion(), pendingQuestion()];

    $this->postJson('/api/v1/questions/review', ['approve' => [$a->id, $b->id], 'reject' => [$c->id]])
        ->assertOk()
        ->assertExactJson(['data' => ['approved' => [$a->id, $b->id], 'rejected' => [$c->id]]]);

    expect($a->fresh()->status->value)->toBe('approved')
        ->and($b->fresh()->status->value)->toBe('approved')
        ->and($c->fresh()->status->value)->toBe('rejected');
});

it('hides rejected questions from the bank unless asked for', function () {
    pendingQuestion();
    $rejected = pendingQuestion();
    $this->postJson('/api/v1/questions/review', ['reject' => [$rejected->id]])->assertOk();

    $this->getJson('/api/v1/questions')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/questions?filter[status]=rejected')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $rejected->id);
});

it('includes options with correctness in the list only when asked', function () {
    pendingQuestion();

    $this->getJson('/api/v1/questions?filter[status]=pending_review')->assertOk()->assertJsonMissingPath('data.0.options');
    $this->getJson('/api/v1/questions?filter[status]=pending_review&include=options')->assertOk()
        ->assertJsonCount(3, 'data.0.options')
        ->assertJsonPath('data.0.options.0.is_correct', true);
    $this->getJson('/api/v1/questions?include=tags')->assertStatus(400);
});

it('only accepts own questions that are waiting for review', function () {
    $approved = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
    $foreign = Question::factory()->create(['status' => 'pending_review']);
    $system = Question::factory()->system()->create(['status' => 'pending_review']);
    $pending = pendingQuestion();

    $this->postJson('/api/v1/questions/review', ['approve' => [$pending->id, $approved->id, $foreign->id], 'reject' => [$system->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['approve.1', 'approve.2', 'reject.0'])
        ->assertJsonMissingValidationErrors('approve.0');

    expect($pending->fresh()->status->value)->toBe('pending_review')
        ->and($foreign->fresh()->status->value)->toBe('pending_review');
});

it('validates the request', function () {
    $q = pendingQuestion();

    $this->postJson('/api/v1/questions/review', [])->assertUnprocessable()->assertJsonValidationErrors(['approve', 'reject']);
    $this->postJson('/api/v1/questions/review', ['approve' => [$q->id], 'reject' => [$q->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('reject');
    $this->postJson('/api/v1/questions/review', ['approve' => ['abc']])->assertUnprocessable()->assertJsonValidationErrors('approve.0');
});

it('lets a pending question be edited and approved one at a time', function () {
    $q = pendingQuestion();

    $this->patchJson("/api/v1/questions/{$q->id}", ['stem' => 'Edited?'])->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->patchJson("/api/v1/questions/{$q->id}", ['status' => 'approved'])->assertOk()->assertJsonPath('data.status', 'approved');
    $this->patchJson("/api/v1/questions/{$q->id}", ['status' => 'rejected'])->assertUnprocessable(); // reject through /questions/review
});
