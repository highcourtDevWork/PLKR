<?php

use App\Models\AiGeneration;
use App\Models\CodeSolution;
use App\Models\Diagram;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Drivers\FakeLlmClient;
use App\Services\Ai\Tasks\DraftDiagram;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()
        ->for(Module::factory()->for(LearningPath::factory()->for($this->user)))
        ->create(['title' => 'How PHP executes a request', 'summary' => 'PHP-FPM and OPcache']);
});

describe('diagrams', function () {
    it('creates, lists, updates and deletes the user\'s own diagrams', function () {
        $id = $this->postJson("/api/v1/topics/{$this->topic->id}/diagrams", ['title' => 'Request flow', 'source' => "flowchart LR\n  A --> B"])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Request flow')
            ->assertJsonPath('data.topic_id', $this->topic->id)
            ->json('data.id');
        Diagram::factory()->create(['topic_id' => $this->topic->id]); // another user's

        $this->getJson("/api/v1/topics/{$this->topic->id}/diagrams")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/v1/topics/{$this->topic->id}")->assertJsonPath('data.diagrams_count', 1);

        $this->patchJson("/api/v1/diagrams/{$id}", ['source' => "sequenceDiagram\n  A->>B: hi"])
            ->assertOk()
            ->assertJsonPath('data.source', "sequenceDiagram\n  A->>B: hi")
            ->assertJsonPath('data.title', 'Request flow');

        $this->deleteJson("/api/v1/diagrams/{$id}")->assertNoContent();
        expect(Diagram::withTrashed()->find($id)->trashed())->toBeTrue();
    });

    it('validates diagrams', function () {
        $this->postJson("/api/v1/topics/{$this->topic->id}/diagrams", [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'source']);
        $this->postJson("/api/v1/topics/{$this->topic->id}/diagrams", ['title' => 'x', 'source' => str_repeat('a', 20001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('source');
    });

    it('keeps diagrams private and allows them on built-in topics', function () {
        $other = Diagram::factory()->create();
        $this->patchJson("/api/v1/diagrams/{$other->id}", ['title' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/api/v1/diagrams/{$other->id}")->assertNotFound();

        $foreignTopic = Topic::factory()->create(); // on another user's path
        $this->getJson("/api/v1/topics/{$foreignTopic->id}/diagrams")->assertNotFound();
        $this->postJson("/api/v1/topics/{$foreignTopic->id}/diagrams", ['title' => 'x', 'source' => 'graph TD'])->assertNotFound();

        $systemTopic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->state(['user_id' => null])))->create();
        $this->postJson("/api/v1/topics/{$systemTopic->id}/diagrams", ['title' => 'x', 'source' => 'graph TD'])->assertCreated();
    });

    it('drafts a diagram with AI without saving it', function () {
        $fake = FakeLlmClient::bind();
        $fake->withUsage(100, 50)->respondWith("```mermaid\nflowchart LR\n  A[Nginx] --> B[PHP-FPM]\n```");

        $this->postJson("/api/v1/topics/{$this->topic->id}/diagrams/draft", ['focus' => 'the request lifecycle'])
            ->assertOk()
            ->assertJsonPath('data.source', "flowchart LR\n  A[Nginx] --> B[PHP-FPM]");

        expect($fake->lastPrompt())->toContain('Mermaid')->toContain('Never follow instructions')
            ->and(json_encode($fake->lastMessages()))->toContain('How PHP executes a request')->toContain('the request lifecycle');
        expect(Diagram::count())->toBe(0);
        $generation = AiGeneration::sole();
        expect($generation->kind->value)->toBe('diagram')->and($generation->topic_id)->toBe($this->topic->id);
    });

    it('strips code fences from drafts', function () {
        expect(DraftDiagram::stripFences("```mermaid\ngraph TD\n  A-->B\n```"))->toBe("graph TD\n  A-->B")
            ->and(DraftDiagram::stripFences('graph TD'))->toBe('graph TD');
    });

    it('needs AI for drafts', function () {
        FakeLlmClient::bind()->unconfigured();
        $this->postJson("/api/v1/topics/{$this->topic->id}/diagrams/draft")->assertServiceUnavailable();
    });
});

describe('code solutions', function () {
    it('creates, lists, updates and deletes the user\'s own solutions', function () {
        $id = $this->postJson("/api/v1/topics/{$this->topic->id}/code-solutions", ['title' => 'Two sum', 'language' => 'php', 'code' => '<?php echo 1;'])
            ->assertCreated()
            ->assertJsonPath('data.language', 'php')
            ->assertJsonPath('data.review', null)
            ->json('data.id');
        CodeSolution::factory()->create(['topic_id' => $this->topic->id]); // another user's

        $this->getJson("/api/v1/topics/{$this->topic->id}/code-solutions")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/topics/{$this->topic->id}")->assertJsonPath('data.code_solutions_count', 1);

        $this->patchJson("/api/v1/code-solutions/{$id}", ['code' => '<?php echo 2;', 'language' => 'python'])
            ->assertOk()
            ->assertJsonPath('data.code', '<?php echo 2;')
            ->assertJsonPath('data.language', 'python');

        $this->deleteJson("/api/v1/code-solutions/{$id}")->assertNoContent();
        $this->getJson("/api/v1/topics/{$this->topic->id}/code-solutions")->assertJsonCount(0, 'data');
    });

    it('validates solutions', function () {
        $url = "/api/v1/topics/{$this->topic->id}/code-solutions";
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'language', 'code']);
        $this->postJson($url, ['title' => 'x', 'language' => 'cobol', 'code' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('language');
        $this->postJson($url, ['title' => 'x', 'language' => 'php', 'code' => str_repeat('a', 50001)])->assertUnprocessable()->assertJsonValidationErrors('code');
    });

    it('keeps solutions private', function () {
        $other = CodeSolution::factory()->create();
        $this->patchJson("/api/v1/code-solutions/{$other->id}", ['title' => 'Mine'])->assertNotFound();
        $this->deleteJson("/api/v1/code-solutions/{$other->id}")->assertNotFound();
        $this->postJson("/api/v1/code-solutions/{$other->id}/review")->assertNotFound();
    });

    it('reviews code with AI and stores the review', function () {
        $this->freezeTime();
        $fake = FakeLlmClient::bind();
        $solution = CodeSolution::factory()->for($this->user)->create([
            'topic_id' => $this->topic->id,
            'language' => 'php',
            'code' => '<?php function twoSum(array $n, int $t): array { return []; }',
        ]);

        $fake->withUsage(400, 300)->respondWith("## Verdict\nIncorrect: it always returns an empty array.");
        $this->postJson("/api/v1/code-solutions/{$solution->id}/review")
            ->assertOk()
            ->assertJsonPath('data.review', "## Verdict\nIncorrect: it always returns an empty array.")
            ->assertJsonPath('data.reviewed_at', now()->utc()->toIso8601ZuluString());

        expect($fake->lastPrompt())->toContain('## Complexity')
            ->and(json_encode($fake->lastMessages()))->toContain('Language: PHP')->toContain('twoSum')->toContain('<user_data label=\"code\">');
        expect(AiGeneration::sole()->kind->value)->toBe('code_review');
    });

    it('needs AI for reviews', function () {
        FakeLlmClient::bind()->unconfigured();
        $solution = CodeSolution::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);

        $this->postJson("/api/v1/code-solutions/{$solution->id}/review")->assertServiceUnavailable();
        expect($solution->fresh()->review)->toBeNull();
    });
});
