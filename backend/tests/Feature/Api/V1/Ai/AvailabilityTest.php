<?php

use App\Jobs\RunAiGeneration;
use App\Models\AiConversation;
use App\Models\AiGeneration;
use App\Models\AiMessage;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\AiBudget;
use App\Services\Ai\Drivers\FakeLlmClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'UTC']);
    $this->actingAs($this->user);
    $this->fake = FakeLlmClient::bind();
    config(['learnos_ai.daily_token_budget' => 1000]);
});

function spend(User $user, int $tokens, ?Carbon $at = null): void
{
    AiGeneration::factory()->for($user)->create(['input_tokens' => $tokens, 'output_tokens' => 0, 'created_at' => $at ?? now()]);
}

it('reports usage against the daily budget', function () {
    spend($this->user, 300);
    $conversation = AiConversation::factory()->for($this->user)->create();
    $message = new AiMessage;
    $message->ai_conversation_id = $conversation->id;
    $message->role = 'assistant';
    $message->content = 'hi';
    $message->input_tokens = 150;
    $message->output_tokens = 50;
    $message->save();
    spend(User::factory()->create(), 999); // another user's

    $this->getJson('/api/v1/ai/usage')
        ->assertOk()
        ->assertExactJson(['data' => [
            'configured' => true,
            'provider' => 'fake',
            'model' => 'fake-model',
            'tokens_today' => 500,
            'daily_budget' => 1000,
            'remaining' => 500,
            'resets_at' => now()->addDay()->startOfDay()->toIso8601ZuluString(),
        ]]);
});

it('counts tokens of deleted conversations', function () {
    $conversation = AiConversation::factory()->for($this->user)->create();
    $message = new AiMessage;
    $message->ai_conversation_id = $conversation->id;
    $message->role = 'assistant';
    $message->content = 'hi';
    $message->input_tokens = 400;
    $message->output_tokens = 0;
    $message->save();
    $conversation->delete();

    $this->getJson('/api/v1/ai/usage')->assertJsonPath('data.tokens_today', 400);
});

it('rejects AI calls over the daily budget with 429', function () {
    Carbon::setTestNow('2026-12-01 18:00:00');
    spend($this->user, 1000);
    $conversation = AiConversation::factory()->for($this->user)->create();

    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])
        ->assertStatus(429)
        ->assertHeader('Retry-After', (string) (6 * 3600))
        ->assertJsonPath('retry_after', 6 * 3600)
        ->assertJsonPath('message', 'You have used your daily AI budget. It resets at midnight in your timezone.');
    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'hi'])->assertStatus(429);
    $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => 1])->assertStatus(429);

    $this->fake->assertNotCalled();
    $this->getJson('/api/v1/ai/usage')->assertJsonPath('data.remaining', 0);
})->after(fn () => Carbon::setTestNow());

it('resets the budget at midnight in the user\'s timezone', function () {
    // 23:30 UTC on Dec 1 is already 00:30 on Dec 2 in Zurich (UTC+1).
    Carbon::setTestNow('2026-12-01 23:30:00');
    spend($this->user, 1000, Carbon::parse('2026-12-01 22:00:00')); // 23:00 Zurich time, Dec 1

    $this->user->update(['timezone' => 'UTC']);
    $this->getJson('/api/v1/ai/usage')->assertJsonPath('data.tokens_today', 1000);

    $this->user->update(['timezone' => 'Europe/Zurich']);
    $this->getJson('/api/v1/ai/usage')
        ->assertJsonPath('data.tokens_today', 0)
        ->assertJsonPath('data.resets_at', '2026-12-02T23:00:00Z');

    $this->fake->respondWith('ok');
    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])->assertOk();
})->after(fn () => Carbon::setTestNow());

it('fails a queued generation when the budget ran out before it ran', function () {
    Queue::fake();
    $topic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => $topic->id])->assertStatus(202)->json('data.id');
    spend($this->user, 1000);

    (new RunAiGeneration($id))->handle(app(AiBudget::class));

    expect(AiGeneration::find($id)->status->value)->toBe('failed')
        ->and(AiGeneration::find($id)->error)->toContain('daily AI budget');
    $this->fake->assertNotCalled();
});

it('returns 503 when AI is not configured', function () {
    $this->fake->unconfigured();
    $conversation = AiConversation::factory()->for($this->user)->create();

    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])
        ->assertStatus(503)
        ->assertExactJson(['message' => 'AI is not configured.']);
    $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'hi'])->assertStatus(503);
    $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => 1])->assertStatus(503);

    $this->getJson('/api/v1/ai/usage')->assertOk()->assertJsonPath('data.configured', false);
    // Reading history still works.
    $this->getJson('/api/v1/ai/conversations')->assertOk();
});

it('returns 502 when the provider fails', function () {
    $this->fake->failNext();

    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])
        ->assertStatus(502)
        ->assertExactJson(['message' => 'AI request failed.']);
    expect(AiGeneration::count())->toBe(0);
});

it('rate-limits the AI endpoints per user', function () {
    config(['learnos_ai.rate_limit_per_minute' => 2]);
    $this->fake->respondWith('a', 'b', 'c');

    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])->assertOk();
    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])->assertOk();
    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])->assertStatus(429)->assertHeader('Retry-After');

    // Another user has their own allowance.
    $this->actingAs(User::factory()->create());
    $this->postJson('/api/v1/ai/explain', ['text' => 'x', 'level' => 'eli5'])->assertOk();
    // Reading isn't throttled.
    $this->getJson('/api/v1/ai/usage')->assertOk();
});

it('requires authentication', function (string $method, string $uri) {
    auth()->logout();
    $this->app['auth']->forgetGuards();

    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/ai/usage'],
    ['GET', '/api/v1/ai/conversations'],
    ['POST', '/api/v1/ai/conversations'],
    ['GET', '/api/v1/ai/generations'],
    ['POST', '/api/v1/ai/generations'],
    ['POST', '/api/v1/questions/review'],
]);
