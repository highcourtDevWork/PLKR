<?php

use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Tag;
use App\Models\Topic;
use App\Models\User;
use App\Services\LearningPaths\LearningContentService;
use Database\Seeders\SystemContentSeeder;
use Database\Seeders\SystemQuestionSeeder;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
});

function choicePayload(array $over = []): array
{
    return [
        'topic_id' => test()->topic->id,
        'type' => 'single_choice',
        'category' => 'concept',
        'difficulty' => 2,
        'stem' => 'Which method eager-loads a relationship?',
        'options' => [
            ['body' => '`with()`', 'is_correct' => true, 'explanation' => 'Loads it in one extra query.'],
            ['body' => '`load()` inside a loop', 'is_correct' => false],
        ],
        ...$over,
    ];
}

it('creates a choice question with options and tags', function () {
    $tag = Tag::factory()->for($this->user)->create();

    $this->postJson('/api/v1/questions', choicePayload([
        'tag_ids' => [$tag->id],
        'references' => [['title' => 'Docs', 'url' => 'https://laravel.com/docs/eloquent-relationships']],
    ]))->assertCreated()
        ->assertJsonPath('data.type', 'single_choice')
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.source', 'manual')
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.options.0.is_correct', true)
        ->assertJsonPath('data.options.1.position', 1)
        ->assertJsonPath('data.topic.id', $this->topic->id)
        ->assertJsonPath('data.learning_path.id', $this->topic->module->learning_path_id)
        ->assertJsonPath('data.references.0.title', 'Docs')
        ->assertJsonCount(1, 'data.tags');
});

it('creates open questions without options and keeps code fields only for coding', function () {
    $this->postJson('/api/v1/questions', choicePayload([
        'type' => 'coding', 'options' => [], 'code_language' => 'php', 'starter_code' => '$x = 1;', 'expected_answer' => '$x = 2;',
    ]))->assertCreated()->assertJsonPath('data.code_language', 'php')->assertJsonCount(0, 'data.options');

    $this->postJson('/api/v1/questions', choicePayload([
        'type' => 'short_answer', 'options' => [], 'code_language' => 'php', 'expected_answer' => 'A pivot table',
    ]))->assertCreated()->assertJsonPath('data.code_language', null);
});

it('enforces the option rules of each type', function (array $over, string $message) {
    $this->postJson('/api/v1/questions', choicePayload($over))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['options' => $message]);
})->with([
    'single with two correct' => [['options' => [['body' => 'a', 'is_correct' => true], ['body' => 'b', 'is_correct' => true]]], 'exactly 1'],
    'single with none correct' => [['options' => [['body' => 'a', 'is_correct' => false], ['body' => 'b', 'is_correct' => false]]], 'exactly 1'],
    'single with one option' => [['options' => [['body' => 'a', 'is_correct' => true]]], 'at least 2'],
    'multi with none correct' => [['type' => 'multi_choice', 'options' => [['body' => 'a', 'is_correct' => false], ['body' => 'b', 'is_correct' => false]]], 'at least 1'],
    'true/false with three options' => [['type' => 'true_false', 'options' => [['body' => 'True', 'is_correct' => true], ['body' => 'False', 'is_correct' => false], ['body' => 'Maybe', 'is_correct' => false]]], 'exactly 2'],
    'open with options' => [['type' => 'long_answer'], 'no options'],
]);

it('validates fields', function () {
    $this->postJson('/api/v1/questions', [
        'type' => 'essay', 'category' => 'trivia', 'difficulty' => 6,
        'references' => [['title' => 'X', 'url' => 'javascript:alert(1)']], 'status' => 'pending_review',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['topic_id', 'type', 'category', 'difficulty', 'stem', 'references.0.url', 'status']);
});

it('accepts system topics but not another user\'s topic', function () {
    $system = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->system()))->create();

    $this->postJson('/api/v1/questions', choicePayload(['topic_id' => $system->id]))->assertCreated();
    $this->postJson('/api/v1/questions', choicePayload(['topic_id' => Topic::factory()->create()->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('topic_id');
});

it('lists own and system questions, newest first, with filters', function () {
    $system = Question::factory()->system()->create(['topic_id' => $this->topic->id, 'difficulty' => 4, 'created_at' => now()->subDay()]);
    $own = Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id, 'category' => 'debugging']);
    Question::factory()->create(); // another user's
    Question::factory()->for($this->user)->create(['status' => 'archived']);

    $this->getJson('/api/v1/questions')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $own->id)
        ->assertJsonPath('data.1.is_system', true)
        ->assertJsonPath('data.1.options_count', 3)
        ->assertJsonMissingPath('data.0.options');

    $this->getJson('/api/v1/questions?filter[type]=short_answer&filter[category]=debugging')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    $this->getJson('/api/v1/questions?filter[difficulty]=3,4')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $system->id);
    $this->getJson('/api/v1/questions?filter[owner]=system')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/questions?filter[learning_path_id]={$this->topic->module->learning_path_id}")->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/questions?filter[status]=archived')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/questions?filter[secret]=1')->assertStatus(400);
});

it('shows the answers of a visible question', function () {
    $question = Question::factory()->system()->create();

    $this->getJson("/api/v1/questions/{$question->id}")->assertOk()
        ->assertJsonPath('data.can_edit', false)
        ->assertJsonCount(3, 'data.options')
        ->assertJsonPath('data.options.0.is_correct', true);
});

it('updates a question and replaces its options', function () {
    $question = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);

    $this->patchJson("/api/v1/questions/{$question->id}", [
        'type' => 'multi_choice',
        'options' => [['body' => 'a', 'is_correct' => true], ['body' => 'b', 'is_correct' => true], ['body' => 'c', 'is_correct' => false]],
    ])->assertOk()->assertJsonCount(3, 'data.options')->assertJsonPath('data.options.1.is_correct', true);

    $this->patchJson("/api/v1/questions/{$question->id}", ['stem' => 'Reworded?'])
        ->assertOk()->assertJsonPath('data.stem', 'Reworded?')->assertJsonCount(3, 'data.options');
});

it('checks a type change against the stored options', function () {
    $question = Question::factory()->for($this->user)->create(['type' => QuestionType::MultiChoice, 'topic_id' => $this->topic->id]);

    // the stored multi-choice options have two correct answers, which single choice doesn't allow
    $this->patchJson("/api/v1/questions/{$question->id}", ['type' => 'single_choice'])
        ->assertUnprocessable()->assertJsonValidationErrors(['options' => 'exactly 1']);

    $this->patchJson("/api/v1/questions/{$question->id}", ['type' => 'long_answer'])
        ->assertOk()->assertJsonCount(0, 'data.options');

    $this->patchJson("/api/v1/questions/{$question->id}", ['type' => 'single_choice'])
        ->assertUnprocessable()->assertJsonValidationErrors(['options' => 'at least 2']);
});

it('keeps the system bank read-only and hides other users\' questions', function () {
    $system = Question::factory()->system()->create();
    $foreign = Question::factory()->create();

    $this->patchJson("/api/v1/questions/{$system->id}", ['stem' => 'X'])->assertForbidden();
    $this->deleteJson("/api/v1/questions/{$system->id}")->assertForbidden();
    $this->getJson("/api/v1/questions/{$foreign->id}")->assertNotFound();
    $this->patchJson("/api/v1/questions/{$foreign->id}", ['stem' => 'X'])->assertNotFound();
    $this->deleteJson("/api/v1/questions/{$foreign->id}")->assertNotFound();
});

it('soft-deletes own questions', function () {
    $question = Question::factory()->for($this->user)->create();

    $this->deleteJson("/api/v1/questions/{$question->id}")->assertNoContent();

    expect($question->fresh()->trashed())->toBeTrue();
});

it('soft-deletes the questions of a deleted topic', function () {
    $question = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);

    app(LearningContentService::class)->deleteTopic($this->topic);

    expect($question->fresh()->trashed())->toBeTrue();
});

it('counts visible, non-archived questions on the topic page', function () {
    Question::factory()->for($this->user)->count(2)->create(['topic_id' => $this->topic->id]);
    Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'status' => 'archived']);
    Question::factory()->system()->create(['topic_id' => $this->topic->id]);

    $this->getJson("/api/v1/topics/{$this->topic->id}")->assertOk()->assertJsonPath('data.questions_count', 3);
});

it('seeds a valid, idempotent system bank', function () {
    $this->seed([SystemContentSeeder::class, SystemQuestionSeeder::class, SystemQuestionSeeder::class]);

    $questions = Question::whereNull('user_id')->with('options')->get();
    expect($questions)->toHaveCount(25);

    foreach ($questions as $question) {
        $correct = $question->options->where('is_correct', true)->count();
        match (true) {
            ! $question->type->hasOptions() => expect($question->options)->toBeEmpty(),
            $question->type->hasSingleAnswer() => expect($correct)->toBe(1, $question->stem),
            default => expect($correct)->toBeGreaterThanOrEqual(1),
        };
    }
});
