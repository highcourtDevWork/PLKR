<?php

use App\Jobs\RunAiGeneration;
use App\Models\AiGeneration;
use App\Models\Flashcard;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Note;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\RevisionSchedule;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\AiBudget;
use App\Services\Ai\Drivers\FakeLlmClient;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()
        ->for(Module::factory()->for(LearningPath::factory()->for($this->user)))
        ->create(['title' => 'Indexes']);
    $this->fake = FakeLlmClient::bind();
});

function questionsRequest(array $params = []): array
{
    return ['kind' => 'questions', 'topic_id' => test()->topic->id, 'params' => ['count' => 3, 'difficulty' => 4, 'types' => ['single_choice', 'true_false', 'short_answer'], ...$params]];
}

function aiQuestions(): array
{
    return ['questions' => [
        ['type' => 'single_choice', 'category' => 'concept', 'stem' => 'What does a B-tree index speed up?', 'expected_answer' => null,
            'explanation' => 'Range and equality lookups.', 'code_language' => null, 'starter_code' => null, 'options' => [
                ['body' => 'Lookups', 'is_correct' => true, 'explanation' => null],
                ['body' => 'Inserts', 'is_correct' => false, 'explanation' => 'They get slower.'],
            ]],
        ['type' => 'true_false', 'category' => 'concept', 'stem' => 'A composite index can serve a query on its second column alone.', 'expected_answer' => null,
            'explanation' => 'Leftmost prefix rule.', 'code_language' => null, 'starter_code' => null, 'options' => [
                ['body' => 'True', 'is_correct' => false, 'explanation' => null],
                ['body' => 'False', 'is_correct' => true, 'explanation' => null],
            ]],
        ['type' => 'short_answer', 'category' => 'practical', 'stem' => 'Name the MySQL statement that shows the query plan.', 'expected_answer' => 'EXPLAIN',
            'explanation' => null, 'code_language' => 'sql', 'starter_code' => null, 'options' => []],
    ]];
}

it('queues a generation and returns 202', function () {
    Queue::fake();

    $this->postJson('/api/v1/ai/generations', questionsRequest())
        ->assertStatus(202)
        ->assertJsonPath('data.kind', 'questions')
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.topic', ['id' => $this->topic->id, 'title' => 'Indexes'])
        ->assertJsonPath('data.params.count', 3)
        ->assertJsonPath('data.params.prompt', 'generate_questions/v2');

    Queue::assertPushed(RunAiGeneration::class, fn (RunAiGeneration $job) => $job->generationId === AiGeneration::sole()->id);
    $this->fake->assertNotCalled();
});

it('generates questions as pending_review AI questions on the topic', function () {
    $this->fake->withUsage(1000, 2000)->respondWithJson(aiQuestions());

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest())->assertStatus(202)->json('data.id');

    $generation = AiGeneration::find($id);
    expect($generation->status->value)->toBe('succeeded')
        ->and($generation->output['question_ids'])->toHaveCount(3)
        ->and($generation->input_tokens)->toBe(1000)
        ->and($generation->completed_at)->not->toBeNull();

    $questions = Question::with('options')->get();
    expect($questions)->toHaveCount(3);
    foreach ($questions as $question) {
        expect($question->status->value)->toBe('pending_review')
            ->and($question->source->value)->toBe('ai')
            ->and($question->user_id)->toBe($this->user->id)
            ->and($question->topic_id)->toBe($this->topic->id)
            ->and($question->difficulty)->toBe(4)
            ->and($question->ai_generation_id)->toBe($id);
    }
    expect($questions->firstWhere('type.value', 'short_answer')->code_language)->toBeNull(); // only coding keeps it

    $this->getJson("/api/v1/ai/generations/{$id}")->assertOk()->assertJsonPath('data.status', 'succeeded');
    $this->getJson("/api/v1/questions?filter[status]=pending_review&filter[ai_generation_id]={$id}")
        ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.ai_generation_id', $id);
    expect($this->fake->lastPrompt())->toContain('exactly 3 questions')->toContain('difficulty 4')->toContain('Topic: Indexes');
});

it('fails without inserting anything when the output is not JSON', function () {
    $this->fake->respondWith('Sorry, here are some questions: 1. What is…');

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest())->assertStatus(202)->json('data.id');

    $this->getJson("/api/v1/ai/generations/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error', 'The AI returned output that is not valid JSON.')
        ->assertJsonPath('data.input_tokens', 100); // the tokens were spent all the same
    expect(Question::count())->toBe(0)->and(QuestionOption::count())->toBe(0);
});

it('fails without inserting anything when one item breaks the question rules', function (array $broken, string $error) {
    $output = aiQuestions();
    $output['questions'][2] = [...$output['questions'][2], ...$broken];
    $this->fake->respondWithJson($output);

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest())->json('data.id');

    $generation = AiGeneration::find($id);
    expect($generation->status->value)->toBe('failed')
        ->and($generation->error)->toContain($error)
        ->and(Question::count())->toBe(0)
        ->and(QuestionOption::count())->toBe(0);
})->with([
    'open question with options' => [['options' => [['body' => 'a', 'is_correct' => true], ['body' => 'b', 'is_correct' => false]]], 'questions.2.options'],
    'type not requested' => [['type' => 'coding', 'options' => []], 'questions.2.type'],
    'missing stem' => [['stem' => ''], 'questions.2.stem'],
    'open question without expected answer' => [['expected_answer' => null], 'questions.2.expected_answer'],
    'unknown category' => [['category' => 'trivia'], 'questions.2.category'],
]);

it('fails when a choice question has the wrong number of correct options', function () {
    $output = aiQuestions();
    $output['questions'][0]['options'][1]['is_correct'] = true;
    $this->fake->respondWithJson($output);

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest())->json('data.id');

    expect(AiGeneration::find($id)->error)->toContain('questions.0.options')->toContain('exactly 1 option')
        ->and(Question::count())->toBe(0);
});

it('fails when the model returns the wrong number of items', function () {
    $output = aiQuestions();
    array_pop($output['questions']);
    $this->fake->respondWithJson($output);

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest())->json('data.id');

    expect(AiGeneration::find($id)->status->value)->toBe('failed')->and(Question::count())->toBe(0);
});

it('keeps pending questions out of quizzes and revision until approved', function () {
    $this->fake->respondWithJson(aiQuestions());
    $this->postJson('/api/v1/ai/generations', questionsRequest());
    $question = Question::first();

    $this->postJson('/api/v1/quiz-attempts', ['scope_type' => 'topic', 'scope_id' => $this->topic->id, 'mode' => 'practice', 'question_count' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors(['scope_id' => 'no approved questions']);
    $this->postJson("/api/v1/questions/{$question->id}/revision")->assertUnprocessable()->assertJsonValidationErrors('question');
    expect(RevisionSchedule::count())->toBe(0);

    $this->postJson('/api/v1/questions/review', ['approve' => Question::pluck('id')->all()])->assertOk();

    $this->postJson('/api/v1/quiz-attempts', ['scope_type' => 'topic', 'scope_id' => $this->topic->id, 'mode' => 'practice', 'question_count' => 5])
        ->assertCreated()->assertJsonPath('data.question_count', 3);
    $this->postJson("/api/v1/questions/{$question->id}/revision")->assertSuccessful();
});

it('generates flashcards and enrolls them', function () {
    $this->fake->respondWithJson(['cards' => [
        ['front' => 'What is a covering index?', 'back' => 'One that holds every column the query needs.', 'hint' => null],
        ['front' => 'Leftmost prefix rule?', 'back' => 'A composite index serves queries on its leading columns.', 'hint' => 'order'],
    ]]);

    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'flashcards', 'topic_id' => $this->topic->id, 'params' => ['count' => 2]])->json('data.id');

    $generation = AiGeneration::find($id);
    expect($generation->status->value)->toBe('succeeded')
        ->and($generation->output['flashcard_ids'])->toHaveCount(2);
    $cards = Flashcard::all();
    expect($cards)->toHaveCount(2)
        ->and($cards->pluck('source.value')->unique()->all())->toBe(['ai'])
        ->and($cards->pluck('topic_id')->unique()->all())->toBe([$this->topic->id])
        ->and(RevisionSchedule::where('user_id', $this->user->id)->count())->toBe(2);
});

it('fails flashcards without inserting when a card is invalid', function () {
    $this->fake->respondWithJson(['cards' => [
        ['front' => 'ok', 'back' => 'ok', 'hint' => null],
        ['front' => 'ok', 'back' => '', 'hint' => null],
    ]]);

    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'flashcards', 'topic_id' => $this->topic->id, 'params' => ['count' => 2]])->json('data.id');

    expect(AiGeneration::find($id)->error)->toContain('cards.1.back')
        ->and(Flashcard::count())->toBe(0)
        ->and(RevisionSchedule::count())->toBe(0);
});

it('generates a note and an examples note', function (string $kind, string $noteKind, string $prompt) {
    $this->fake->respondWithJson(['title' => 'Indexes in practice', 'body' => "## Summary\nText"]);

    $id = $this->postJson('/api/v1/ai/generations', ['kind' => $kind, 'topic_id' => $this->topic->id, 'params' => ['focus' => 'composite indexes']])->json('data.id');

    $generation = AiGeneration::find($id);
    $note = Note::sole();
    expect($generation->status->value)->toBe('succeeded')
        ->and($generation->output)->toBe(['note_id' => $note->id])
        ->and($generation->params['prompt'])->toBe($prompt)
        ->and($note->kind->value)->toBe($noteKind)
        ->and($note->source->value)->toBe('ai')
        ->and($note->topic_id)->toBe($this->topic->id)
        ->and($this->fake->lastPrompt())->toContain('<user_data label="focus">');
})->with([
    ['notes', 'general', 'generate_notes/v1'],
    ['examples', 'example', 'generate_examples/v1'],
]);

it('fails when the topic was deleted before the job ran', function () {
    Queue::fake();
    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => $this->topic->id])->json('data.id');
    $this->topic->delete();

    (new RunAiGeneration($id))->handle(app(AiBudget::class));

    expect(AiGeneration::find($id)->error)->toBe('The topic no longer exists.');
    $this->fake->assertNotCalled();
});

it('fails with a generic error when the provider fails', function () {
    $this->fake->failNext();

    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => $this->topic->id])->json('data.id');

    expect(AiGeneration::find($id)->only(['status', 'error']))->toMatchArray(['error' => 'AI request failed.'])
        ->and(Note::count())->toBe(0);
});

it('runs a generation once', function () {
    $this->fake->respondWithJson(['title' => 'T', 'body' => 'B']);
    $id = $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => $this->topic->id])->json('data.id');

    (new RunAiGeneration($id))->handle(app(AiBudget::class));

    $this->fake->assertCalledTimes(1);
    expect(Note::count())->toBe(1);
});

it('generates English text-format questions with optional focus', function () {
    $this->fake->respondWithJson(['questions' => [
        [
            'type' => 'short_answer',
            'category' => 'communication',
            'stem' => 'Rewrite politely: "Send me the report now."',
            'expected_answer' => 'Could you please send me the report when you have a moment?',
            'explanation' => 'Indirect requests sound more professional in workplace emails.',
            'code_language' => null,
            'starter_code' => null,
            'options' => [],
        ],
        [
            'type' => 'long_answer',
            'category' => 'communication',
            'stem' => 'Write a 3-sentence follow-up email after a project delay.',
            'expected_answer' => 'Acknowledge the delay, state the new ETA, and offer next steps politely.',
            'explanation' => 'Clear accountability and a concrete timeline maintain stakeholder trust.',
            'code_language' => null,
            'starter_code' => null,
            'options' => [],
        ],
    ]]);

    $id = $this->postJson('/api/v1/ai/generations', questionsRequest([
        'count' => 2,
        'types' => ['short_answer', 'long_answer'],
        'focus' => 'Business email tone and polite requests',
    ]))->assertStatus(202)->json('data.id');

    $generation = AiGeneration::find($id);
    expect($generation->status->value)->toBe('succeeded')
        ->and($generation->params['focus'])->toBe('Business email tone and polite requests')
        ->and($this->fake->lastPrompt())->toContain('<user_data label="focus">')
        ->and($this->fake->lastPrompt())->toContain('Business email tone and polite requests');

    $questions = Question::all();
    expect($questions)->toHaveCount(2)
        ->and($questions->pluck('type.value')->all())->toBe(['short_answer', 'long_answer'])
        ->and($questions->pluck('category.value')->unique()->all())->toBe(['communication']);
});

it('validates params per kind', function () {
    Queue::fake();

    $this->postJson('/api/v1/ai/generations', questionsRequest(['count' => 11, 'difficulty' => 0, 'types' => ['essay'], 'focus' => str_repeat('x', 501)]))
        ->assertUnprocessable()->assertJsonValidationErrors(['params.count', 'params.difficulty', 'params.types.0', 'params.focus']);
    $this->postJson('/api/v1/ai/generations', ['kind' => 'flashcards', 'topic_id' => $this->topic->id, 'params' => ['count' => 21]])
        ->assertUnprocessable()->assertJsonValidationErrors(['params.count']);
    $this->postJson('/api/v1/ai/generations', ['kind' => 'notes', 'topic_id' => $this->topic->id, 'params' => ['focus' => str_repeat('x', 501)]])
        ->assertUnprocessable()->assertJsonValidationErrors(['params.focus']);
    $this->postJson('/api/v1/ai/generations', ['kind' => 'explain', 'topic_id' => Topic::factory()->create()->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['kind', 'topic_id']);

    Queue::assertNothingPushed();
    expect(AiGeneration::count())->toBe(0);
});

it('lists own generations with filters and hides other users\' (404)', function () {
    AiGeneration::factory()->for($this->user)->create(['kind' => 'questions', 'status' => 'failed', 'topic_id' => $this->topic->id]);
    AiGeneration::factory()->for($this->user)->create();
    $other = AiGeneration::factory()->create();

    $this->getJson('/api/v1/ai/generations')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/ai/generations?filter[status]=failed')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.topic.title', 'Indexes');
    $this->getJson('/api/v1/ai/generations?filter[kind]=notes')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/ai/generations?filter[topic_id]={$this->topic->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/ai/generations/{$other->id}")->assertNotFound();
});
