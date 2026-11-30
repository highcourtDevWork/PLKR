<?php

use App\Models\AiConversation;
use App\Models\AiGeneration;
use App\Models\AiMessage;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Note;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Drivers\FakeLlmClient;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()
        ->for(Module::factory()->for(LearningPath::factory()->for($this->user)))
        ->create(['title' => 'Queues']);
    $this->fake = FakeLlmClient::bind();
});

function conversation(array $over = []): AiConversation
{
    return AiConversation::factory()->for(test()->user)->create($over);
}

it('creates a conversation with a context and lists own conversations', function () {
    $this->postJson('/api/v1/ai/conversations', ['purpose' => 'tutor', 'context_type' => 'topic', 'context_id' => $this->topic->id])
        ->assertCreated()
        ->assertJsonPath('data.purpose', 'tutor')
        ->assertJsonPath('data.title', null)
        ->assertJsonPath('data.context', ['type' => 'topic', 'id' => $this->topic->id, 'title' => 'Queues'])
        ->assertJsonPath('data.provider', 'fake')
        ->assertJsonPath('data.model', 'fake-model');

    AiConversation::factory()->create(); // another user's

    $this->getJson('/api/v1/ai/conversations')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/ai/conversations?filter[purpose]=assistant')->assertOk()->assertJsonCount(0, 'data');
    $this->fake->assertNotCalled();
});

it('validates purpose and context', function () {
    $foreignNote = Note::factory()->create();
    $foreignTopic = Topic::factory()->create();

    $this->postJson('/api/v1/ai/conversations', ['purpose' => 'kb_qa', 'title' => str_repeat('x', 201)])
        ->assertUnprocessable()->assertJsonValidationErrors(['purpose', 'title']);
    $this->postJson('/api/v1/ai/conversations', ['purpose' => 'assistant', 'context_type' => 'note', 'context_id' => $foreignNote->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['context_id' => 'invalid']);
    $this->postJson('/api/v1/ai/conversations', ['purpose' => 'assistant', 'context_type' => 'topic', 'context_id' => $foreignTopic->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['context_id']);
    $this->postJson('/api/v1/ai/conversations', ['purpose' => 'assistant', 'context_type' => 'topic'])
        ->assertUnprocessable()->assertJsonValidationErrors(['context_id']);
});

it('sends a turn, stores both messages with tokens and auto-titles the conversation', function () {
    $conversation = conversation(['title' => null]);
    $this->fake->withUsage(321, 45)->respondWith('A queue defers slow work.');

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'What is a queue for?'])
        ->assertCreated()
        ->assertJsonPath('data.user_message.role', 'user')
        ->assertJsonPath('data.user_message.content', 'What is a queue for?')
        ->assertJsonPath('data.assistant_message.role', 'assistant')
        ->assertJsonPath('data.assistant_message.content', 'A queue defers slow work.')
        ->assertJsonPath('data.assistant_message.input_tokens', 321)
        ->assertJsonPath('data.assistant_message.output_tokens', 45)
        ->assertJsonPath('data.assistant_message.finish_reason', 'stop');

    expect(AiMessage::count())->toBe(2)
        ->and($conversation->fresh()->title)->toBe('What is a queue for?')
        ->and($this->fake->lastPrompt())->toContain('LearnOS study assistant');

    $this->getJson("/api/v1/ai/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.messages')
        ->assertJsonPath('data.messages.0.role', 'user')
        ->assertJsonPath('data.messages.1.role', 'assistant');
});

it('sends a bounded history, oldest first', function () {
    config(['learnos_ai.history_messages' => 4]);
    $conversation = conversation();
    foreach (range(1, 6) as $i) {
        $message = new AiMessage;
        $message->ai_conversation_id = $conversation->id;
        $message->role = $i % 2 ? 'user' : 'assistant';
        $message->content = "message {$i}";
        $message->save();
    }
    $this->fake->respondWith('ok');

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'next'])->assertCreated();

    $sent = array_map(fn ($m) => $m->content, $this->fake->lastMessages());
    expect($sent)->toBe(['message 3', 'message 4', 'message 5', 'message 6', 'next']);
});

it('uses the system prompt of the purpose', function (string $purpose, string $marker) {
    $conversation = conversation(['purpose' => $purpose]);
    $this->fake->respondWith('ok');

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'hi'])->assertCreated();

    expect($this->fake->calls()[0]['system'])->toContain($marker);
})->with([
    ['assistant', 'study assistant'],
    ['explain', 'LearnOS explainer'],
    ['tutor', 'Socratic tutor'],
]);

it('includes the topic and the user\'s notes on it as delimited context', function () {
    Note::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'title' => 'My queue note', 'body' => 'Use Redis in production.']);
    Note::factory()->create(['topic_id' => $this->topic->id, 'body' => 'Someone else\'s secret']);
    $conversation = conversation(['context_type' => 'topic', 'context_id' => $this->topic->id]);
    $this->fake->respondWith('ok');

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'Summarise'])->assertCreated();

    expect($this->fake->lastPrompt())
        ->toContain('<user_data label="topic">')
        ->toContain('Topic: Queues')
        ->toContain('<user_data label="note">')
        ->toContain('Use Redis in production.')
        ->not->toContain('Someone else');
});

it('never sends note content when the user disabled note context', function () {
    $this->user->update(['ai_use_notes_context' => false]);
    $note = Note::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'title' => 'Private title', 'body' => 'Private body']);
    $this->fake->respondWith('ok', 'ok');

    $onTopic = conversation(['context_type' => 'topic', 'context_id' => $this->topic->id]);
    $this->postJson("/api/v1/ai/conversations/{$onTopic->id}/messages", ['content' => 'Summarise'])->assertCreated();
    expect($this->fake->lastPrompt())->toContain('Topic: Queues')->not->toContain('Private');

    $onNote = conversation(['context_type' => 'note', 'context_id' => $note->id]);
    $this->postJson("/api/v1/ai/conversations/{$onNote->id}/messages", ['content' => 'Summarise'])->assertCreated();
    expect($this->fake->lastPrompt())->not->toContain('Private');
});

it('stores nothing when the provider fails', function () {
    $conversation = conversation();
    $this->fake->failNext();

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'hi'])
        ->assertStatus(502)
        ->assertExactJson(['message' => 'AI request failed.']);

    expect(AiMessage::count())->toBe(0);
});

it('caps the messages returned with a conversation to the newest ones', function () {
    config(['learnos_ai.conversation_message_cap' => 3]);
    $conversation = conversation();
    foreach (range(1, 5) as $i) {
        $message = new AiMessage;
        $message->ai_conversation_id = $conversation->id;
        $message->role = 'user';
        $message->content = "m{$i}";
        $message->save();
    }

    $this->getJson("/api/v1/ai/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath('data.messages.*.content', ['m3', 'm4', 'm5']);
});

it('renames and soft-deletes a conversation', function () {
    $conversation = conversation();

    $this->patchJson("/api/v1/ai/conversations/{$conversation->id}", ['title' => 'Renamed'])
        ->assertOk()->assertJsonPath('data.title', 'Renamed');
    $this->patchJson("/api/v1/ai/conversations/{$conversation->id}", ['title' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('title');

    $this->deleteJson("/api/v1/ai/conversations/{$conversation->id}")->assertNoContent();
    $this->getJson("/api/v1/ai/conversations/{$conversation->id}")->assertNotFound();
    expect(AiConversation::withTrashed()->find($conversation->id)->trashed())->toBeTrue();
});

it('hides other users\' conversations (404)', function () {
    $other = AiConversation::factory()->create();

    $this->getJson("/api/v1/ai/conversations/{$other->id}")->assertNotFound();
    $this->patchJson("/api/v1/ai/conversations/{$other->id}", ['title' => 'x'])->assertNotFound();
    $this->deleteJson("/api/v1/ai/conversations/{$other->id}")->assertNotFound();
    $this->postJson("/api/v1/ai/conversations/{$other->id}/messages", ['content' => 'hi'])->assertNotFound();
    $this->fake->assertNotCalled();
});

it('validates the message content', function () {
    $conversation = conversation();

    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('content');
});

it('removes AI data when the account is deleted', function () {
    $conversation = conversation();
    $this->fake->respondWithJson(['questions' => [[
        'type' => 'short_answer', 'category' => 'concept', 'stem' => 'Why queues?', 'expected_answer' => 'Async work',
        'explanation' => null, 'code_language' => null, 'starter_code' => null, 'options' => [],
    ]]])->respondWith('ok');
    $this->postJson('/api/v1/ai/generations', ['kind' => 'questions', 'topic_id' => $this->topic->id, 'params' => ['count' => 1, 'difficulty' => 2, 'types' => ['short_answer']]])
        ->assertStatus(202);
    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'hi'])->assertCreated();

    $this->deleteJson('/api/v1/me', ['password' => 'password'])->assertNoContent();

    expect(AiConversation::withTrashed()->count())->toBe(0)
        ->and(AiMessage::count())->toBe(0)
        ->and(AiGeneration::count())->toBe(0)
        ->and(Question::withTrashed()->count())->toBe(0);
});
