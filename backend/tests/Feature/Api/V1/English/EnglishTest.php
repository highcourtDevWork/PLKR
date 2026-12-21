<?php

use App\Models\AiGeneration;
use App\Models\Flashcard;
use App\Models\PracticePrompt;
use App\Models\PracticeSubmission;
use App\Models\Question;
use App\Models\RevisionSchedule;
use App\Models\User;
use App\Models\VocabularyWord;
use App\Services\Ai\Drivers\FakeLlmClient;
use Database\Seeders\EnglishContentSeeder;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'Asia/Kolkata']);
    $this->actingAs($this->user);
    $this->fake = FakeLlmClient::bind();
});

function seedWords(int $count): void
{
    foreach (range(1, $count) as $i) {
        VocabularyWord::create([
            'word' => "word{$i}", 'part_of_speech' => 'noun', 'cefr_level' => 'B2', 'domain' => $i % 2 ? 'it' : 'professional',
            'ipa' => '/w/', 'definition' => "Meaning {$i}", 'example' => "Example {$i}.",
        ]);
    }
}

function practicePrompt(array $over = []): PracticePrompt
{
    return PracticePrompt::create(['kind' => 'email', 'title' => 'Ask for leave', 'level' => 'beginner', 'body' => 'Ask for three days.', ...$over]);
}

function submitText(array $over = []): array
{
    return test()->postJson('/api/v1/practice-submissions', [
        'kind' => 'email', 'response_text' => 'I want take leave from Monday.', ...$over,
    ])->assertCreated()->json('data');
}

function englishFeedback(array $over = []): array
{
    return [
        'ratings' => ['grammar' => 3, 'vocabulary' => 4, 'clarity' => 5, 'tone' => 3],
        'summary' => 'Clear request.',
        'corrected_text' => 'I would like to take leave from Monday.',
        'corrections' => [['original' => 'I want take', 'corrected' => 'I would like to take', 'reason' => 'Use "to" after "want".']],
        'strengths' => ['Short and clear'],
        'improvements' => ['Polite requests'],
        ...$over,
    ];
}

describe('daily words', function () {
    it('introduces five words per local day and returns the same ones all day', function () {
        seedWords(12);
        $this->travelTo('2026-12-21 10:00:00'); // 15:30 in Kolkata

        $first = $this->getJson('/api/v1/english/daily-words')->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.word', 'word1')
            ->assertJsonPath('data.0.status', 'new')
            ->assertJsonPath('meta', ['date' => '2026-12-21', 'remaining' => 7])
            ->json('data.*.id');
        expect($this->getJson('/api/v1/english/daily-words')->json('data.*.id'))->toBe($first);

        $this->travelTo('2026-12-21 19:00:00'); // already the 22nd in Kolkata
        $this->getJson('/api/v1/english/daily-words')
            ->assertJsonPath('data.0.word', 'word6')
            ->assertJsonPath('meta', ['date' => '2026-12-22', 'remaining' => 2]);

        $this->travelTo('2026-12-23 10:00:00');
        $this->getJson('/api/v1/english/daily-words')->assertJsonCount(2, 'data')->assertJsonPath('meta.remaining', 0);
        $this->travelTo('2026-12-24 10:00:00');
        $this->getJson('/api/v1/english/daily-words')->assertOk()->assertJsonCount(0, 'data');
    });

    it('keeps words per user and skips words picked from the list', function () {
        seedWords(8);
        $this->patchJson('/api/v1/vocabulary/'.VocabularyWord::where('word', 'word1')->value('id').'/status', ['status' => 'known'])->assertOk();

        $this->getJson('/api/v1/english/daily-words')->assertJsonCount(5, 'data')->assertJsonPath('data.0.word', 'word2');

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/english/daily-words')->assertJsonPath('data.0.word', 'word1');
    });
});

describe('vocabulary', function () {
    it('puts a word into revision once, pauses it when known and resumes it', function () {
        seedWords(1);
        $url = '/api/v1/vocabulary/'.VocabularyWord::sole()->id.'/status';

        $this->patchJson($url, ['status' => 'learning'])->assertOk()->assertJsonPath('data.status', 'learning');
        $this->patchJson($url, ['status' => 'learning'])->assertOk();
        $card = Flashcard::where('user_id', $this->user->id)->sole();
        expect($card->front)->toContain('word1')
            ->and($card->back)->toContain('Meaning 1')
            ->and(RevisionSchedule::sole()->is_suspended)->toBeFalse();

        $this->patchJson($url, ['status' => 'known'])->assertJsonPath('data.status', 'known');
        expect(RevisionSchedule::sole()->is_suspended)->toBeTrue();

        $this->patchJson($url, ['status' => 'learning'])->assertOk();
        expect(RevisionSchedule::sole()->is_suspended)->toBeFalse();

        $card->delete(); // deleted in Flashcards: learning the word again makes a new card
        $this->patchJson($url, ['status' => 'learning'])->assertOk();
        expect(Flashcard::sole()->id)->not->toBe($card->id);
    });

    it('rejects an invalid status', function (mixed $status) {
        seedWords(1);
        $this->patchJson('/api/v1/vocabulary/'.VocabularyWord::sole()->id.'/status', ['status' => $status])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    })->with(['new', 'mastered', null]);

    it('lists words with the user\'s own status and filters', function () {
        seedWords(4);
        $id = VocabularyWord::where('word', 'word3')->value('id');
        $this->patchJson("/api/v1/vocabulary/{$id}/status", ['status' => 'learning']);
        $this->actingAs(User::factory()->create());
        $this->patchJson("/api/v1/vocabulary/{$id}/status", ['status' => 'known']);
        $this->actingAs($this->user);

        $this->getJson('/api/v1/vocabulary')->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.status', null)->assertJsonPath('data.2.status', 'learning');
        expect($this->getJson('/api/v1/vocabulary?filter[status]=learning')->json('data.*.word'))->toBe(['word3'])
            ->and($this->getJson('/api/v1/vocabulary?filter[status]=known')->json('data'))->toBe([])
            ->and($this->getJson('/api/v1/vocabulary?filter[status]=unseen')->json('data.*.word'))->toBe(['word1', 'word2', 'word4'])
            ->and($this->getJson('/api/v1/vocabulary?filter[domain]=professional')->json('data.*.word'))->toBe(['word2', 'word4'])
            ->and($this->getJson('/api/v1/vocabulary?filter[q]=Meaning 4')->json('data.*.word'))->toBe(['word4'])
            ->and($this->getJson('/api/v1/vocabulary?filter[q]=%25')->json('data'))->toBe([]);
        $this->getJson('/api/v1/vocabulary?filter[domain]=sport')->assertUnprocessable();
    });
});

describe('practice', function () {
    it('lists prompts by kind with the user\'s own count', function () {
        $prompt = practicePrompt();
        practicePrompt(['kind' => 'speaking', 'title' => 'Your day']);
        submitText(['practice_prompt_id' => $prompt->id]);
        $this->actingAs(User::factory()->create());
        submitText(['practice_prompt_id' => $prompt->id]);

        $this->getJson('/api/v1/practice-prompts')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/practice-prompts?filter[kind]=email')->assertJsonCount(1, 'data')->assertJsonPath('data.0.submissions_count', 1);
        $this->getJson('/api/v1/practice-prompts?filter[kind]=song')->assertUnprocessable();
    });

    it('saves a text without calling the AI, and takes the kind from the prompt', function () {
        $this->fake->unconfigured();
        $prompt = practicePrompt(['kind' => 'speaking']);

        $saved = submitText(['practice_prompt_id' => $prompt->id, 'kind' => 'email', 'is_spoken' => true]);

        expect($saved)->toMatchArray(['kind' => 'speaking', 'is_spoken' => true, 'score' => null, 'feedback' => null])
            ->and($saved['prompt']['title'])->toBe('Ask for leave');
        $this->postJson("/api/v1/practice-submissions/{$saved['id']}/feedback")->assertServiceUnavailable();
        expect(PracticeSubmission::count())->toBe(1);
    });

    it('validates a submission', function (array $body, string $field) {
        $this->postJson('/api/v1/practice-submissions', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'no kind or prompt' => [['response_text' => 'A long enough text.'], 'kind'],
        'unknown prompt' => [['practice_prompt_id' => 999, 'response_text' => 'A long enough text.'], 'practice_prompt_id'],
        'too short' => [['kind' => 'email', 'response_text' => 'Hi'], 'response_text'],
        'too long' => [['kind' => 'email', 'response_text' => str_repeat('a', 3001)], 'response_text'],
    ]);

    it('gives feedback once, with a score computed from the ratings', function () {
        $id = submitText()['id'];
        $this->fake->respondWithJson(englishFeedback());

        $this->postJson("/api/v1/practice-submissions/{$id}/feedback")->assertOk()
            ->assertJsonPath('data.score', 75)
            ->assertJsonPath('data.feedback.corrections.0.corrected', 'I would like to take');
        expect(AiGeneration::sole()->kind->value)->toBe('english_feedback');

        $this->postJson("/api/v1/practice-submissions/{$id}/feedback")->assertConflict();
        $this->fake->assertCalledTimes(1);
    });

    it('stores nothing when the AI answer is invalid, and can be retried', function () {
        $id = submitText()['id'];
        $this->fake->respondWithJson(englishFeedback(['ratings' => ['grammar' => 9]]));
        $this->postJson("/api/v1/practice-submissions/{$id}/feedback")->assertStatus(502);
        expect(PracticeSubmission::sole()->feedback)->toBeNull()->and(AiGeneration::count())->toBe(0);

        $this->fake->respondWithJson(englishFeedback());
        $this->postJson("/api/v1/practice-submissions/{$id}/feedback")->assertOk();
    });

    it('shows history newest first and hides other users\' texts', function () {
        $first = submitText()['id'];
        $second = submitText()['id'];
        expect($this->getJson('/api/v1/practice-submissions')->assertOk()->json('data.*.id'))->toBe([$second, $first]);

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/practice-submissions')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/practice-submissions/{$first}")->assertNotFound();
        $this->postJson("/api/v1/practice-submissions/{$first}/feedback")->assertNotFound();
    });
});

it('requires authentication', function (string $method, string $url) {
    auth()->forgetGuards();
    $this->json($method, "/api/v1/{$url}")->assertUnauthorized();
})->with([['GET', 'english/daily-words'], ['GET', 'vocabulary'], ['GET', 'practice-prompts'], ['POST', 'practice-submissions']]);

it('seeds the English content once', function () {
    $this->seed([EnglishContentSeeder::class, EnglishContentSeeder::class]);

    $questions = Question::whereNull('user_id')->with('options')->get();
    expect(VocabularyWord::count())->toBe(100)
        ->and(PracticePrompt::count())->toBe(35)
        ->and($questions)->toHaveCount(34);
    foreach ($questions as $question) {
        expect($question->options->where('is_correct', true))->toHaveCount(1)
            ->and($question->options->pluck('position')->all())->toBe([0, 1, 2, 3]);
    }
});
