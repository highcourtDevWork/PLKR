<?php

use App\Enums\ScheduleState;
use App\Models\Flashcard;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Note;
use App\Models\RevisionSchedule;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
});

it('requires authentication', function () {
    auth()->logout();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/flashcards')->assertUnauthorized();
    $this->postJson('/api/v1/flashcards', [])->assertUnauthorized();
});

it('creates a card and enrolls it in revision', function () {
    $this->postJson('/api/v1/flashcards', [
        'topic_id' => $this->topic->id, 'front' => 'What does `with()` do?', 'back' => 'Eager-loads a relation.', 'hint' => 'N+1',
    ])->assertCreated()
        ->assertJsonPath('data.front', 'What does `with()` do?')
        ->assertJsonPath('data.hint', 'N+1')
        ->assertJsonPath('data.source', 'manual')
        ->assertJsonPath('data.is_system', false)
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.topic.id', $this->topic->id)
        ->assertJsonPath('data.schedule.state', 'new')
        ->assertJsonPath('data.schedule.is_suspended', false);

    $schedule = RevisionSchedule::sole();
    expect($schedule->user_id)->toBe($this->user->id)
        ->and($schedule->topic_id)->toBe($this->topic->id)
        ->and($schedule->state)->toBe(ScheduleState::New)
        ->and($schedule->due_at->lte(now()))->toBeTrue();
});

it('creates unfiled cards and cards on system topics, but not on another user\'s topic', function () {
    $system = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->system()))->create();

    $this->postJson('/api/v1/flashcards', ['front' => 'Q', 'back' => 'A'])->assertCreated()->assertJsonPath('data.topic_id', null);
    $this->postJson('/api/v1/flashcards', ['topic_id' => $system->id, 'front' => 'Q', 'back' => 'A'])->assertCreated();
    $this->postJson('/api/v1/flashcards', ['topic_id' => Topic::factory()->create()->id, 'front' => 'Q', 'back' => 'A'])
        ->assertUnprocessable()->assertJsonValidationErrors('topic_id');
});

it('validates fields', function () {
    $this->postJson('/api/v1/flashcards', ['front' => '', 'hint' => str_repeat('x', 256), 'topic_id' => 'abc'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['front', 'back', 'hint', 'topic_id']);
});

it('lists own and system cards with filters', function () {
    $note = Note::factory()->for($this->user)->create();
    $own = Flashcard::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'front' => 'Explain eager loading', 'note_id' => $note->id]);
    $system = Flashcard::factory()->system()->create(['topic_id' => null, 'back' => 'Uses a 100% LIKE match', 'created_at' => now()->subDay()]);
    Flashcard::factory()->create(); // another user's
    $trashedTopic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
    Flashcard::factory()->for($this->user)->create(['topic_id' => $trashedTopic->id]);
    $trashedTopic->delete();
    RevisionSchedule::factory()->for($this->user)->forItem($own)->create();

    $this->getJson('/api/v1/flashcards')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $own->id)
        ->assertJsonPath('data.0.schedule.state', 'new')
        ->assertJsonPath('data.1.id', $system->id)
        ->assertJsonPath('data.1.is_system', true)
        ->assertJsonPath('data.1.can_edit', false)
        ->assertJsonPath('data.1.schedule', null);

    $this->getJson("/api/v1/flashcards?filter[topic_id]={$this->topic->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    $this->getJson("/api/v1/flashcards?filter[note_id]={$note->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/flashcards?filter[q]=eager')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    $this->getJson('/api/v1/flashcards?filter[q]=100%')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $system->id);
    $this->getJson('/api/v1/flashcards?filter[secret]=1')->assertStatus(400);
});

it('shows own and system cards, hides other users\' cards', function () {
    $system = Flashcard::factory()->system()->create();

    $this->getJson("/api/v1/flashcards/{$system->id}")->assertOk()->assertJsonPath('data.can_edit', false);
    $this->getJson('/api/v1/flashcards/'.Flashcard::factory()->create()->id)->assertNotFound();
});

it('updates a card and keeps the schedule topic in sync', function () {
    $card = Flashcard::factory()->for($this->user)->create(['topic_id' => null]);
    RevisionSchedule::factory()->for($this->user)->forItem($card)->create();

    $this->patchJson("/api/v1/flashcards/{$card->id}", ['back' => 'New back', 'topic_id' => $this->topic->id])
        ->assertOk()
        ->assertJsonPath('data.back', 'New back')
        ->assertJsonPath('data.front', $card->front);

    expect(RevisionSchedule::sole()->topic_id)->toBe($this->topic->id);
});

it('rejects writes to system cards (403) and other users\' cards (404)', function () {
    $system = Flashcard::factory()->system()->create();
    $other = Flashcard::factory()->create();

    $this->patchJson("/api/v1/flashcards/{$system->id}", ['front' => 'x'])->assertForbidden();
    $this->deleteJson("/api/v1/flashcards/{$system->id}")->assertForbidden();
    $this->patchJson("/api/v1/flashcards/{$other->id}", ['front' => 'x'])->assertNotFound();
    $this->deleteJson("/api/v1/flashcards/{$other->id}")->assertNotFound();
});

it('soft-deletes a card, and its schedule drops out of the queue', function () {
    $card = Flashcard::factory()->for($this->user)->create();
    RevisionSchedule::factory()->for($this->user)->forItem($card)->create();
    $this->getJson('/api/v1/revision/queue')->assertJsonCount(1, 'data');

    $this->deleteJson("/api/v1/flashcards/{$card->id}")->assertNoContent();

    expect($card->fresh()->trashed())->toBeTrue()->and(RevisionSchedule::count())->toBe(1);
    $this->getJson('/api/v1/revision/queue')->assertJsonCount(0, 'data');
});

it('creates cards from a note, filed under its topic and enrolled', function () {
    $note = Note::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);

    $this->postJson("/api/v1/notes/{$note->id}/flashcards", ['cards' => [
        ['front' => 'One?', 'back' => '1'],
        ['front' => 'Two?', 'back' => '2', 'hint' => 'after one'],
    ]])->assertCreated()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.note_id', $note->id)
        ->assertJsonPath('data.0.topic_id', $this->topic->id)
        ->assertJsonPath('data.1.hint', 'after one')
        ->assertJsonPath('data.1.schedule.state', 'new');

    expect(RevisionSchedule::where('user_id', $this->user->id)->where('topic_id', $this->topic->id)->count())->toBe(2);
});

it('validates cards from a note and hides other users\' notes', function () {
    $note = Note::factory()->for($this->user)->create();

    $this->postJson("/api/v1/notes/{$note->id}/flashcards", ['cards' => []])->assertUnprocessable()->assertJsonValidationErrors('cards');
    $this->postJson("/api/v1/notes/{$note->id}/flashcards", ['cards' => array_fill(0, 51, ['front' => 'a', 'back' => 'b'])])
        ->assertUnprocessable()->assertJsonValidationErrors('cards');
    $this->postJson("/api/v1/notes/{$note->id}/flashcards", ['cards' => [['front' => 'a']]])
        ->assertUnprocessable()->assertJsonValidationErrors('cards.0.back');
    $this->postJson('/api/v1/notes/'.Note::factory()->create()->id.'/flashcards', ['cards' => [['front' => 'a', 'back' => 'b']]])
        ->assertNotFound();
});

it('counts visible cards on the topic page and deletes them with the topic', function () {
    Flashcard::factory()->for($this->user)->count(2)->create(['topic_id' => $this->topic->id]);
    Flashcard::factory()->create(['topic_id' => $this->topic->id]); // another user's (not visible)

    $this->getJson("/api/v1/topics/{$this->topic->id}")->assertOk()->assertJsonPath('data.flashcards_count', 2);

    $this->deleteJson("/api/v1/topics/{$this->topic->id}")->assertNoContent();
    expect(Flashcard::where('topic_id', $this->topic->id)->count())->toBe(0)
        ->and(Flashcard::onlyTrashed()->where('topic_id', $this->topic->id)->count())->toBe(3);
});
