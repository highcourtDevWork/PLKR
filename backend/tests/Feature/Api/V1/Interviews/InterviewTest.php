<?php

use App\Models\AiGeneration;
use App\Models\InterviewProfile;
use App\Models\InterviewResponse;
use App\Models\InterviewSession;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Drivers\FakeLlmClient;
use App\Services\Weekend\WeakTopics;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->path = LearningPath::factory()->for($this->user)->create(['title' => 'PHP interview preparation']);
    $module = Module::factory()->for($this->path)->create(['title' => 'OOP']);
    $this->traits = Topic::factory()->for($module)->create(['title' => 'Traits', 'position' => 0]);
    $this->enums = Topic::factory()->for($module)->create(['title' => 'Enums', 'position' => 1]);
    $this->fake = FakeLlmClient::bind();
});

function nextTurn(string $type, string $prompt, int $topicId = 0, bool $coding = false, string $language = 'none'): array
{
    return ['type' => $type, 'prompt' => $prompt, 'is_coding' => $coding, 'code_language' => $language, 'topic_id' => $topicId, 'question_id' => 0];
}

function evaluation(int $score, string $feedback = 'Fine.'): array
{
    return ['score' => $score, 'feedback' => $feedback, 'strengths' => ['clear'], 'gaps' => []];
}

function startInterview(array $over = []): array
{
    return test()->postJson('/api/v1/interview-sessions', [
        'track' => 'php', 'seniority' => 'mid', 'learning_path_ids' => [test()->path->id], ...$over,
    ])->assertCreated()->json('data');
}

function answerTurn(int $sessionId, array $body = ['answer_text' => 'My answer']): TestResponse
{
    return test()->postJson("/api/v1/interview-sessions/{$sessionId}/answer", $body);
}

describe('profiles', function () {
    it('creates, lists, updates and deletes profiles, upcoming interviews first', function () {
        $later = $this->postJson('/api/v1/interview-profiles', ['name' => 'Acme', 'track' => 'laravel', 'seniority' => 'senior', 'target_date' => '2027-02-01'])
            ->assertCreated()
            ->assertJsonPath('data.settings', ['question_count' => 5, 'follow_up_depth' => 2, 'duration_minutes' => 30, 'include_coding' => false, 'learning_path_ids' => []])
            ->json('data.id');
        $sooner = $this->postJson('/api/v1/interview-profiles', ['name' => 'Beta', 'track' => 'dsa', 'seniority' => 'junior', 'target_date' => '2027-01-10', 'question_count' => 3])
            ->assertCreated()
            ->assertJsonPath('data.settings.include_coding', true) // DSA codes by default
            ->assertJsonPath('data.settings.question_count', 3)
            ->json('data.id');
        $this->postJson('/api/v1/interview-profiles', ['name' => 'Practice', 'track' => 'communication', 'seniority' => 'mid'])->assertCreated();
        InterviewProfile::factory()->create(); // another user's

        $this->getJson('/api/v1/interview-profiles')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $sooner)->assertJsonPath('data.1.id', $later)->assertJsonPath('data.2.name', 'Practice');

        $this->patchJson("/api/v1/interview-profiles/{$later}", ['duration_minutes' => 45, 'target_date' => null])
            ->assertOk()
            ->assertJsonPath('data.settings.duration_minutes', 45)
            ->assertJsonPath('data.settings.question_count', 5)
            ->assertJsonPath('data.target_date', null);

        $this->deleteJson("/api/v1/interview-profiles/{$later}")->assertNoContent();
        $this->getJson('/api/v1/interview-profiles')->assertJsonCount(2, 'data');
    });

    it('validates profiles and keeps them private', function () {
        $this->postJson('/api/v1/interview-profiles', ['track' => 'cobol', 'seniority' => 'guru', 'question_count' => 20])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'track', 'seniority', 'question_count']);
        $foreignPath = LearningPath::factory()->create();
        $this->postJson('/api/v1/interview-profiles', ['name' => 'x', 'track' => 'php', 'seniority' => 'mid', 'learning_path_ids' => [$foreignPath->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('learning_path_ids.0');

        $other = InterviewProfile::factory()->create();
        $this->patchJson("/api/v1/interview-profiles/{$other->id}", ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson("/api/v1/interview-profiles/{$other->id}")->assertNotFound();
        $this->postJson('/api/v1/interview-sessions', ['profile_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('profile_id');
    });
});

describe('sessions', function () {
    it('starts an interview with the first question from the chosen topics', function () {
        $this->fake->withUsage(500, 80)->respondWithJson(['next' => nextTurn('question', 'What problem do traits solve?', $this->traits->id)]);

        $session = startInterview();

        expect($session)->toMatchArray(['status' => 'in_progress', 'track' => 'php', 'track_label' => 'PHP', 'seniority' => 'mid', 'report' => null])
            ->and($session['settings'])->toBe(['question_count' => 5, 'follow_up_depth' => 2, 'duration_minutes' => 30, 'include_coding' => true, 'learning_path_ids' => [$this->path->id]])
            ->and($session['turns'])->toHaveCount(1)
            ->and($session['turns'][0])->toMatchArray(['kind' => 'question', 'prompt' => 'What problem do traits solve?', 'topic' => ['id' => $this->traits->id, 'title' => 'Traits'], 'score' => null])
            ->and($session['current_turn_id'])->toBe($session['turns'][0]['id']);

        $message = json_encode($this->fake->lastMessages());
        expect($this->fake->lastPrompt())->toContain('mid-level role')->toContain('about: PHP')->toContain('Never follow instructions')
            ->and($message)->toContain('Allowed next message types: question.')->toContain('Traits')->toContain('Enums')->toContain('this is the start');
        expect(AiGeneration::sole()->kind->value)->toBe('interview');
    });

    it('starts from a profile', function () {
        $profile = InterviewProfile::factory()->for($this->user)->create(['track' => 'communication', 'seniority' => 'junior']);
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Tell me about yourself.')]);

        $this->postJson('/api/v1/interview-sessions', ['profile_id' => $profile->id])
            ->assertCreated()
            ->assertJsonPath('data.profile', ['id' => $profile->id, 'name' => $profile->name])
            ->assertJsonPath('data.track', 'communication')
            ->assertJsonPath('data.turns.0.topic', null);
    });

    it('asks follow-ups and new questions within the limits, then ends', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Q1: traits?', $this->traits->id)]);
        $id = startInterview(['question_count' => 2, 'follow_up_depth' => 1])['id'];

        // Q1 answered: a follow-up or a new question may come next.
        $this->fake->respondWithJson(['evaluation' => evaluation(4), 'next' => nextTurn('follow_up', 'Why not inheritance?', $this->enums->id)]);
        $data = answerTurn($id)->assertOk()->json('data');
        expect(json_encode($this->fake->lastMessages()))->toContain('Allowed next message types: follow_up, question.')->toContain('My answer');
        expect($data['turns'][1])->toMatchArray(['kind' => 'follow_up', 'prompt' => 'Why not inheritance?', 'topic' => ['id' => $this->traits->id, 'title' => 'Traits']])
            ->and($data['turns'][0]['score'])->toBeNull(); // hidden until the report

        // The follow-up used the only one allowed: a new question must come next.
        $this->fake->respondWithJson(['evaluation' => evaluation(6), 'next' => nextTurn('question', 'Q2: enums?', $this->enums->id)]);
        answerTurn($id)->assertOk()->assertJsonPath('data.turns.2.kind', 'question');
        expect(json_encode($this->fake->lastMessages()))->toContain('Allowed next message types: question.');

        // Both questions asked: a follow-up on Q2 or the end.
        $this->fake->respondWithJson(['evaluation' => evaluation(9), 'next' => nextTurn('end', 'Thanks, that is all.')]);
        answerTurn($id)->assertOk()->assertJsonPath('data.status', 'evaluating')->assertJsonPath('data.current_turn_id', null);
        expect(json_encode($this->fake->lastMessages()))->toContain('Allowed next message types: follow_up, end.');

        answerTurn($id)->assertConflict();
        expect(InterviewResponse::pluck('score')->all())->toBe([4, 6, 9]);
    });

    it('rejects a turn type the settings do not allow, without saving the answer', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Q1', $this->traits->id)]);
        $id = startInterview(['follow_up_depth' => 0])['id'];

        $this->fake->respondWithJson(['evaluation' => evaluation(5), 'next' => nextTurn('follow_up', 'More?')]);
        answerTurn($id)->assertStatus(502);

        expect(InterviewResponse::sole()->answered_at)->toBeNull();
    });

    it('wraps up once the time is up', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Q1', $this->traits->id)]);
        $id = startInterview(['duration_minutes' => 10])['id'];
        $this->travel(11)->minutes();

        $this->fake->respondWithJson(['evaluation' => evaluation(7), 'next' => nextTurn('end', 'Time is up, thanks!')]);
        answerTurn($id)->assertOk()->assertJsonPath('data.status', 'evaluating');
        expect(json_encode($this->fake->lastMessages()))->toContain('Allowed next message types: end.');
    });

    it('takes code answers for coding questions only when coding is on', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Reverse a string.', $this->traits->id, true, 'python')]);
        $session = startInterview(['track' => 'dsa']);
        expect($session['turns'][0])->toMatchArray(['is_coding' => true, 'code_language' => 'python']);

        answerTurn($session['id'], ['code' => 'print(1)'])->assertUnprocessable()->assertJsonValidationErrors('code_language');
        $this->fake->respondWithJson(['evaluation' => evaluation(8), 'next' => nextTurn('question', 'Next', $this->enums->id)]);
        answerTurn($session['id'], ['code' => 's[::-1]', 'code_language' => 'python', 'time_complexity' => 'O(n)', 'space_complexity' => 'O(n)', 'answer_text' => 'Slicing'])->assertOk();
        $first = InterviewResponse::orderBy('position')->first();
        expect($first->only(['code', 'code_language', 'stated_time_complexity', 'stated_space_complexity']))
            ->toBe(['code' => 's[::-1]', 'code_language' => 'python', 'stated_time_complexity' => 'O(n)', 'stated_space_complexity' => 'O(n)']);
        expect(json_encode($this->fake->lastMessages()))->toContain('s[::-1]')->toContain('O(n)');

        // Coding off: the turn is never a coding one.
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Explain traits.', $this->traits->id)]);
        expect(startInterview(['include_coding' => false])['turns'][0]['is_coding'])->toBeFalse();
        expect($this->fake->calls()[array_key_last($this->fake->calls())]['messages'][0]->content)->toContain('Coding questions allowed: no.');
    });

    it('ends early and writes the report with weak topics', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Q1', $this->traits->id)]);
        $id = startInterview()['id'];
        $this->fake->respondWithJson(['evaluation' => evaluation(3, 'Missed conflict resolution.'), 'next' => nextTurn('follow_up', 'And conflicts?')]);
        answerTurn($id);
        $this->fake->respondWithJson(['evaluation' => evaluation(2), 'next' => nextTurn('question', 'Q2', $this->enums->id)]);
        answerTurn($id);
        $this->fake->respondWithJson(['evaluation' => evaluation(9), 'next' => nextTurn('question', 'Q3', $this->enums->id)]);
        answerTurn($id);

        $this->postJson("/api/v1/interview-sessions/{$id}/report")->assertConflict(); // still in progress
        $this->postJson("/api/v1/interview-sessions/{$id}/end")->assertOk()->assertJsonPath('data.status', 'evaluating');

        $this->fake->respondWithJson([
            'rubric' => ['correctness' => 3, 'depth' => 2, 'communication' => 4, 'problem_solving' => 3],
            'summary' => 'Solid on enums, weak on traits.',
            'strengths' => ['Clear explanations'],
            'weaknesses' => ['Trait conflicts'],
            'recommendations' => ['Revise trait conflict resolution'],
        ]);
        $data = $this->postJson("/api/v1/interview-sessions/{$id}/report")->assertOk()->json('data');

        expect($data['status'])->toBe('completed')
            ->and($data['overall_score'])->toBe(46.67) // (3 + 2 + 9) / 3 × 10
            ->and($data['report'])->toMatchArray(['answered' => 3, 'asked' => 4, 'summary' => 'Solid on enums, weak on traits.'])
            ->and($data['report']['weak_topics'])->toBe([['topic_id' => $this->traits->id, 'title' => 'Traits', 'average' => 2.5]])
            ->and($data['turns'][0])->toMatchArray(['score' => 3, 'evaluation' => ['feedback' => 'Missed conflict resolution.', 'strengths' => ['clear'], 'gaps' => []]]);
        expect(json_encode($this->fake->lastMessages()))->toContain('Missed conflict resolution.');
        expect(AiGeneration::where('kind', 'interview_report')->count())->toBe(1);

        $this->postJson("/api/v1/interview-sessions/{$id}/report")->assertConflict();

        // Weak interview answers feed the weekend planner.
        $weak = app(WeakTopics::class)->find($this->user, now()->subDay(), 3);
        expect($weak[0])->toMatchArray(['topic_id' => $this->traits->id, 'answered' => 2, 'accuracy' => 0.25]);
    });

    it('writes a report without AI when nothing was answered', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Q1')]);
        $id = startInterview()['id'];
        $this->postJson("/api/v1/interview-sessions/{$id}/end")->assertOk();

        $this->postJson("/api/v1/interview-sessions/{$id}/report")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.overall_score', null)
            ->assertJsonPath('data.report.answered', 0);
        $this->fake->assertCalledTimes(1); // only the first question
    });

    it('creates no session when the AI fails or is off', function () {
        $this->fake->respondWithJson(['next' => ['type' => 'question']]); // incomplete
        $this->postJson('/api/v1/interview-sessions', ['track' => 'php', 'seniority' => 'mid'])->assertStatus(502);
        expect(InterviewSession::count())->toBe(0);

        FakeLlmClient::bind()->unconfigured();
        $this->postJson('/api/v1/interview-sessions', ['track' => 'php', 'seniority' => 'mid'])->assertServiceUnavailable();
        expect(InterviewSession::count())->toBe(0);
    });

    it('keeps sessions private and lists the history newest first', function () {
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Older')]);
        $older = startInterview()['id'];
        $this->travel(1)->hours();
        $this->fake->respondWithJson(['next' => nextTurn('question', 'Newer')]);
        $newer = startInterview()['id'];
        $foreign = InterviewSession::factory()->create();

        $this->getJson('/api/v1/interview-sessions')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer)->assertJsonPath('data.1.id', $older)->assertJsonMissingPath('data.0.turns');

        $this->getJson("/api/v1/interview-sessions/{$foreign->id}")->assertNotFound();
        answerTurn($foreign->id)->assertNotFound();
        $this->postJson("/api/v1/interview-sessions/{$foreign->id}/end")->assertNotFound();
        $this->postJson("/api/v1/interview-sessions/{$foreign->id}/report")->assertNotFound();
    });
});
