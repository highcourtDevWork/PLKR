<?php

use App\Enums\QuestionStatus;
use App\Enums\QuestionType;
use App\Enums\Rating;
use App\Enums\ScheduleState;
use App\Models\Flashcard;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\RevisionLog;
use App\Models\RevisionSchedule;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->topic = Topic::factory()->for(Module::factory()->for(LearningPath::factory()->for($this->user)))->create();
});

function ownCardSchedule(array $state = []): RevisionSchedule
{
    $card = Flashcard::factory()->for(test()->user)->create(['topic_id' => test()->topic->id]);

    return RevisionSchedule::factory()->for(test()->user)->forItem($card)->create($state);
}

function questionSchedule(?Question $question = null): RevisionSchedule
{
    $question ??= Question::factory()->for(test()->user)->create(['topic_id' => test()->topic->id]);

    return RevisionSchedule::factory()->for(test()->user)->forItem($question)->create();
}

describe('enrolling', function () {
    it('adds a visible question once (201, then 200)', function () {
        $system = Question::factory()->system()->create();

        $this->postJson("/api/v1/questions/{$system->id}/revision")->assertCreated()
            ->assertJsonPath('data.item_type', 'question')
            ->assertJsonPath('data.question_id', $system->id)
            ->assertJsonPath('data.topic_id', $system->topic_id)
            ->assertJsonPath('data.state', 'new')
            ->assertJsonPath('data.risk', null);
        $this->postJson("/api/v1/questions/{$system->id}/revision")->assertOk();

        expect(RevisionSchedule::count())->toBe(1);
    });

    it('rejects other users\' questions (404) and unapproved ones (422)', function () {
        $this->postJson('/api/v1/questions/'.Question::factory()->create()->id.'/revision')->assertNotFound();

        $draft = Question::factory()->for($this->user)->create(['status' => QuestionStatus::Draft]);
        $this->postJson("/api/v1/questions/{$draft->id}/revision")->assertUnprocessable()->assertJsonValidationErrors('question');
    });

    it('adds many questions and cards at once, skipping enrolled ones', function () {
        $questions = Question::factory()->for($this->user)->count(3)->create(['topic_id' => $this->topic->id]);
        $card = Flashcard::factory()->system()->create();
        questionSchedule($questions[0]);

        $this->postJson('/api/v1/revision/enroll', [
            'question_ids' => $questions->pluck('id')->all(),
            'flashcard_ids' => [$card->id],
        ])->assertOk()->assertExactJson(['data' => ['enrolled' => 3, 'already_enrolled' => 1]]);

        expect(RevisionSchedule::where('user_id', $this->user->id)->whereNotNull('question_id')->where('topic_id', $this->topic->id)->count())->toBe(3)
            ->and(RevisionSchedule::where('flashcard_id', $card->id)->value('topic_id'))->toBe($card->topic_id);

        $this->postJson('/api/v1/revision/enroll', ['question_ids' => $questions->pluck('id')->all()])
            ->assertExactJson(['data' => ['enrolled' => 0, 'already_enrolled' => 3]]);
    });

    it('validates bulk enrolment', function () {
        $hidden = Question::factory()->create();
        $draft = Question::factory()->for($this->user)->create(['status' => QuestionStatus::Draft]);

        $this->postJson('/api/v1/revision/enroll', [])->assertUnprocessable()->assertJsonValidationErrors(['question_ids', 'flashcard_ids']);
        $this->postJson('/api/v1/revision/enroll', ['question_ids' => range(1, 101)])->assertUnprocessable()->assertJsonValidationErrors('question_ids');
        $this->postJson('/api/v1/revision/enroll', ['question_ids' => [$hidden->id]])->assertUnprocessable()->assertJsonValidationErrors('question_ids');
        $this->postJson('/api/v1/revision/enroll', ['question_ids' => [$draft->id]])->assertUnprocessable()->assertJsonValidationErrors('question_ids');
        $this->postJson('/api/v1/revision/enroll', ['flashcard_ids' => [Flashcard::factory()->create()->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('flashcard_ids');

        expect(RevisionSchedule::count())->toBe(0);
    });
});

describe('reviewing', function () {
    it('updates the schedule and writes a log in one go', function () {
        $schedule = ownCardSchedule();

        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 3, 'duration_ms' => 4200])
            ->assertOk()
            ->assertJsonPath('data.schedule.id', $schedule->id)
            ->assertJsonPath('data.schedule.state', 'learning')
            ->assertJsonPath('data.schedule.step', 1)
            ->assertJsonPath('data.schedule.reps', 1)
            ->assertJsonPath('data.rating', 3)
            ->assertJsonPath('data.submitted_rating', 3)
            ->assertJsonPath('data.forced_again', false)
            ->assertJsonPath('data.result', null);

        $schedule->refresh();
        expect($schedule->state)->toBe(ScheduleState::Learning)
            ->and($schedule->stability)->toEqualWithDelta(3.173, 1e-9)
            ->and($schedule->due_at->diffInSeconds(now()->addMinutes(10), true))->toBeLessThan(2.0)
            ->and($schedule->last_reviewed_at)->not->toBeNull();

        $log = RevisionLog::sole();
        expect($log->revision_schedule_id)->toBe($schedule->id)
            ->and($log->user_id)->toBe($this->user->id)
            ->and($log->rating)->toBe(Rating::Good)
            ->and($log->state_before)->toBe(ScheduleState::New)
            ->and($log->stability_before)->toBeNull()
            ->and($log->stability_after)->toEqualWithDelta(3.173, 1e-9)
            ->and($log->retrievability)->toBeNull()
            ->and($log->scheduled_days)->toEqualWithDelta(600 / 86400, 1e-9)
            ->and($log->duration_ms)->toBe(4200);
    });

    it('logs before and after values for a review card', function () {
        $schedule = ownCardSchedule()->forceFill([
            'state' => ScheduleState::Review, 'stability' => 10, 'difficulty' => 5,
            'last_reviewed_at' => now()->subDays(10), 'due_at' => now(), 'reps' => 4,
        ]);
        $schedule->save();

        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 1, 'duration_ms' => 0])
            ->assertOk()->assertJsonPath('data.schedule.state', 'relearning')->assertJsonPath('data.schedule.lapses', 1);

        $log = RevisionLog::sole();
        expect($log->state_before)->toBe(ScheduleState::Review)
            ->and($log->stability_before)->toBe(10.0)
            ->and($log->difficulty_before)->toBe(5.0)
            ->and($log->retrievability)->toEqualWithDelta(0.9, 1e-4)
            ->and($log->elapsed_days)->toEqualWithDelta(10.0, 1e-3)
            ->and($log->stability_after)->toBeLessThan(10.0);
    });

    it('forces Again on a wrong choice answer and reveals the answer', function () {
        $question = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id]);
        $schedule = questionSchedule($question);
        [$right, $wrong] = $question->options->pluck('id')->all();

        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 4, 'duration_ms' => 1000, 'answer' => [$wrong]])
            ->assertOk()
            ->assertJsonPath('data.rating', 1)
            ->assertJsonPath('data.submitted_rating', 4)
            ->assertJsonPath('data.forced_again', true)
            ->assertJsonPath('data.schedule.state', 'learning')
            ->assertJsonPath('data.schedule.step', 0)
            ->assertJsonPath('data.result.is_correct', false)
            ->assertJsonPath('data.result.correct_option_ids', [$right])
            ->assertJsonPath('data.result.options.0.is_correct', true)
            ->assertJsonPath('data.result.explanation', $question->explanation);

        expect(RevisionLog::sole()->rating)->toBe(Rating::Again);
    });

    it('keeps the chosen rating for a right answer, and when no answer is sent', function () {
        $question = Question::factory()->for($this->user)->create(['topic_id' => $this->topic->id, 'type' => QuestionType::MultiChoice]);
        $schedule = questionSchedule($question);
        $correct = $question->options->where('is_correct', true)->pluck('id')->reverse()->values()->all();

        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 2, 'duration_ms' => 1, 'answer' => $correct])
            ->assertOk()->assertJsonPath('data.rating', 2)->assertJsonPath('data.result.is_correct', true);

        $open = questionSchedule(Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id]));
        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $open->id, 'rating' => 3, 'duration_ms' => 1])
            ->assertOk()->assertJsonPath('data.rating', 3)->assertJsonPath('data.result.is_correct', null)
            ->assertJsonPath('data.result.correct_option_ids', []);
    });

    it('rejects answers that can\'t be checked', function () {
        $card = ownCardSchedule();
        $open = questionSchedule(Question::factory()->for($this->user)->open()->create(['topic_id' => $this->topic->id]));
        $choice = questionSchedule();
        $foreignOption = Question::factory()->create()->options->first()->id;

        foreach ([[$card, [1]], [$open, [1]], [$choice, [$foreignOption]]] as [$schedule, $answer]) {
            $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 3, 'duration_ms' => 1, 'answer' => $answer])
                ->assertUnprocessable()->assertJsonValidationErrors('answer');
        }
        expect(RevisionLog::count())->toBe(0);
    });

    it('validates the review', function () {
        $this->postJson('/api/v1/revision/reviews', ['rating' => 5, 'duration_ms' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['schedule_id', 'rating', 'duration_ms']);
    });

    it('hides other users\' schedules and schedules of deleted items (404), refuses suspended ones (409)', function () {
        $other = RevisionSchedule::factory()->create();
        $trashed = ownCardSchedule();
        $trashed->flashcard->delete();
        $suspended = ownCardSchedule(['is_suspended' => true]);
        $payload = fn (RevisionSchedule $s) => ['schedule_id' => $s->id, 'rating' => 3, 'duration_ms' => 1];

        $this->postJson('/api/v1/revision/reviews', $payload($other))->assertNotFound();
        $this->postJson('/api/v1/revision/reviews', $payload($trashed))->assertNotFound();
        $this->postJson('/api/v1/revision/reviews', $payload($suspended))->assertConflict();

        expect(RevisionLog::count())->toBe(0);
    });

    it('leaves the schedule untouched when the log cannot be written', function () {
        $schedule = ownCardSchedule();
        RevisionLog::creating(fn () => throw new RuntimeException('disk full'));

        $this->withoutExceptionHandling();
        expect(fn () => $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 3, 'duration_ms' => 1]))
            ->toThrow(RuntimeException::class);

        $schedule->refresh();
        expect($schedule->state)->toBe(ScheduleState::New)->and($schedule->reps)->toBe(0)->and(RevisionLog::count())->toBe(0);
    });
});

describe('database rules', function () {
    it('requires exactly one item per schedule', function (bool $card, bool $question) {
        $row = [
            'user_id' => $this->user->id, 'state' => 0, 'due_at' => now(),
            'flashcard_id' => $card ? Flashcard::factory()->for($this->user)->create()->id : null,
            'question_id' => $question ? Question::factory()->for($this->user)->create()->id : null,
        ];

        expect(fn () => DB::table('revision_schedules')->insert($row))->toThrow(QueryException::class);
    })->with(['neither' => [false, false], 'both' => [true, true]]);

    it('deletes an account together with its items, schedules and logs', function () {
        $card = ownCardSchedule();
        $own = questionSchedule();
        $system = questionSchedule(Question::factory()->system()->create());
        foreach ([$card, $own, $system] as $schedule) {
            $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();
        }

        $this->deleteJson('/api/v1/me', ['password' => 'password'])->assertNoContent();

        expect(RevisionSchedule::count())->toBe(0)
            ->and(RevisionLog::count())->toBe(0)
            ->and(Flashcard::withTrashed()->count())->toBe(0)
            ->and(Question::withTrashed()->whereKey($system->question_id)->exists())->toBeTrue();
    });
});

describe('schedules', function () {
    it('lists the user\'s schedules with item summaries, ordered by due date', function () {
        $later = ownCardSchedule(['due_at' => now()->addDays(3)]);
        $sooner = questionSchedule();
        RevisionSchedule::factory()->create(); // another user's
        ownCardSchedule()->flashcard->delete(); // deleted item: hidden

        $this->getJson('/api/v1/revision/schedules')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $sooner->id)
            ->assertJsonPath('data.0.item_type', 'question')
            ->assertJsonPath('data.0.item.question_type', 'single_choice')
            ->assertJsonPath('data.0.topic.id', $this->topic->id)
            ->assertJsonPath('data.1.id', $later->id)
            ->assertJsonPath('data.1.item.text', $later->flashcard->front);
    });

    it('filters by state, type, topic, suspension and forgetting risk', function () {
        $new = ownCardSchedule();
        // R(t,S) with S = 10: t = 5 → R = 0.947 (low), t = 20 → R = 0.825 (medium), t = 60 → R = 0.647 (high)
        $low = ownCardSchedule()->forceFill(['state' => ScheduleState::Review, 'stability' => 10, 'difficulty' => 5, 'last_reviewed_at' => now()->subDays(5)]);
        $medium = ownCardSchedule()->forceFill(['state' => ScheduleState::Review, 'stability' => 10, 'difficulty' => 5, 'last_reviewed_at' => now()->subDays(20)]);
        $high = questionSchedule()->forceFill(['state' => ScheduleState::Relearning, 'stability' => 10, 'difficulty' => 5, 'last_reviewed_at' => now()->subDays(60), 'is_suspended' => true]);
        foreach ([$low, $medium, $high] as $s) {
            $s->save();
        }
        $ids = fn ($response) => collect($response->json('data'))->pluck('id')->sort()->values()->all();

        expect($ids($this->getJson('/api/v1/revision/schedules?filter[state]=new')))->toBe([$new->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[state]=review,relearning')))->toBe([$low->id, $medium->id, $high->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[type]=question')))->toBe([$high->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[is_suspended]=true')))->toBe([$high->id])
            ->and($ids($this->getJson("/api/v1/revision/schedules?filter[topic_id]={$this->topic->id}")))->toHaveCount(4)
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[risk]=low')))->toBe([$low->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[risk]=medium')))->toBe([$medium->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[risk]=high')))->toBe([$high->id])
            ->and($ids($this->getJson('/api/v1/revision/schedules?filter[risk]=medium,high')))->toBe([$medium->id, $high->id]);

        $this->getJson('/api/v1/revision/schedules?filter[risk]=low')->assertJsonPath('data.0.risk', 'low');
        $this->getJson('/api/v1/revision/schedules?filter[risk]=high')->assertJsonPath('data.0.risk', 'high');
        $this->getJson('/api/v1/revision/schedules?sort=-last_reviewed_at')->assertJsonPath('data.0.id', $low->id);
        $this->getJson('/api/v1/revision/schedules?filter[state]=done')->assertUnprocessable()->assertJsonValidationErrors('filter.state');
        $this->getJson('/api/v1/revision/schedules?filter[risk]=extreme')->assertUnprocessable()->assertJsonValidationErrors('filter.risk');
        $this->getJson('/api/v1/revision/schedules?filter[type]=note')->assertUnprocessable();
        $this->getJson('/api/v1/revision/schedules?sort=stability')->assertStatus(400);
    });

    it('suspends and resets a schedule', function () {
        $schedule = ownCardSchedule()->forceFill(['state' => ScheduleState::Review, 'stability' => 10, 'difficulty' => 5, 'reps' => 4, 'lapses' => 1, 'last_reviewed_at' => now()->subDay(), 'due_at' => now()->addDays(9)]);
        $schedule->save();

        $this->patchJson("/api/v1/revision/schedules/{$schedule->id}", ['is_suspended' => true])
            ->assertOk()->assertJsonPath('data.is_suspended', true)->assertJsonPath('data.state', 'review');

        $this->patchJson("/api/v1/revision/schedules/{$schedule->id}", ['reset' => true])
            ->assertOk()
            ->assertJsonPath('data.state', 'new')
            ->assertJsonPath('data.stability', null)
            ->assertJsonPath('data.difficulty', null)
            ->assertJsonPath('data.reps', 0)
            ->assertJsonPath('data.lapses', 0)
            ->assertJsonPath('data.last_reviewed_at', null)
            ->assertJsonPath('data.is_suspended', true);

        expect($schedule->fresh()->due_at->lte(now()))->toBeTrue();
    });

    it('validates updates and hides other users\' schedules', function () {
        $schedule = ownCardSchedule();
        $other = RevisionSchedule::factory()->create();

        $this->patchJson("/api/v1/revision/schedules/{$schedule->id}", [])->assertUnprocessable();
        $this->patchJson("/api/v1/revision/schedules/{$schedule->id}", ['is_suspended' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('is_suspended');
        $this->patchJson("/api/v1/revision/schedules/{$other->id}", ['is_suspended' => true])->assertNotFound();
        $this->deleteJson("/api/v1/revision/schedules/{$other->id}")->assertNotFound();
    });

    it('removes an item from revision with its logs', function () {
        $schedule = ownCardSchedule();
        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $schedule->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();

        $this->deleteJson("/api/v1/revision/schedules/{$schedule->id}")->assertNoContent();

        expect(RevisionSchedule::count())->toBe(0)->and(RevisionLog::count())->toBe(0)->and(Flashcard::count())->toBe(1);
    });
});

describe('logs', function () {
    it('lists the history newest first, filtered by local date and topic', function () {
        $this->user->update(['timezone' => 'America/New_York']); // UTC-5 in December
        // 2026-12-01 03:00 UTC is still 2026-11-30 in New York
        $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00', 'UTC'));
        $card = ownCardSchedule();
        $question = questionSchedule(Question::factory()->system()->create());

        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $card->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $this->postJson('/api/v1/revision/reviews', ['schedule_id' => $question->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();

        $this->getJson('/api/v1/revision/logs')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.schedule_id', $question->id)
            ->assertJsonPath('data.0.item_type', 'question')
            ->assertJsonPath('data.0.state_before', 'new')
            ->assertJsonPath('data.1.item.text', $card->flashcard->front)
            ->assertJsonPath('data.1.item.is_deleted', false);

        $this->getJson('/api/v1/revision/logs?filter[from]=2026-11-30&filter[to]=2026-11-30')->assertJsonCount(1, 'data')->assertJsonPath('data.0.schedule_id', $card->id);
        $this->getJson('/api/v1/revision/logs?filter[from]=2026-12-01')->assertJsonCount(1, 'data')->assertJsonPath('data.0.schedule_id', $question->id);
        $this->getJson("/api/v1/revision/logs?filter[topic_id]={$this->topic->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/revision/logs?filter[from]=yesterday')->assertUnprocessable()->assertJsonValidationErrors('filter.from');
    });

    it('only shows the user\'s own logs', function () {
        $other = RevisionSchedule::factory()->create();
        $this->actingAs($other->user)->postJson('/api/v1/revision/reviews', ['schedule_id' => $other->id, 'rating' => 3, 'duration_ms' => 1])->assertOk();

        $this->actingAs($this->user)->getJson('/api/v1/revision/logs')->assertOk()->assertJsonCount(0, 'data');
    });
});
