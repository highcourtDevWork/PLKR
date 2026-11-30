<?php

namespace App\Services\Revision;

use App\Enums\Rating;
use App\Enums\ReviewSource;
use App\Enums\ScheduleState;
use App\Models\Flashcard;
use App\Models\Question;
use App\Models\RevisionLog;
use App\Models\RevisionSchedule;
use App\Models\User;
use App\Services\Quizzes\AnswerGrader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Enrolling items into revision and recording reviews (schedule update + log, in one transaction). */
class ReviewService
{
    public function __construct(
        private FsrsScheduler $scheduler,
        private AnswerGrader $grader,
    ) {}

    /**
     * Adds one item to the user's revision, due now. Idempotent.
     *
     * @return array{0: RevisionSchedule, 1: bool} the schedule and whether it was created
     */
    public function enroll(User $user, Flashcard|Question $item): array
    {
        $key = $item instanceof Flashcard ? 'flashcard_id' : 'question_id';

        $schedule = RevisionSchedule::createOrFirst(
            ['user_id' => $user->id, $key => $item->id],
            ['topic_id' => $item->topic_id, 'state' => ScheduleState::New, 'due_at' => now()],
        );

        return [$schedule, $schedule->wasRecentlyCreated];
    }

    /**
     * Adds many visible items at once (e.g. a quiz's wrong answers). Already-enrolled items are skipped.
     *
     * @param  Collection<int, int|null>  $questionTopics  question id => topic id
     * @param  Collection<int, int|null>  $flashcardTopics  flashcard id => topic id
     * @return array{enrolled: int, already_enrolled: int}
     */
    public function enrollMany(User $user, Collection $questionTopics, Collection $flashcardTopics): array
    {
        $now = now();
        $rows = [];
        foreach ($questionTopics as $id => $topicId) {
            $rows[] = $this->newRow($user, null, $id, $topicId, $now);
        }
        foreach ($flashcardTopics as $id => $topicId) {
            $rows[] = $this->newRow($user, $id, null, $topicId, $now);
        }

        // The unique keys (user_id, question_id) and (user_id, flashcard_id) make this idempotent.
        $created = $rows === [] ? 0 : RevisionSchedule::query()->insertOrIgnore($rows);

        return ['enrolled' => $created, 'already_enrolled' => count($rows) - $created];
    }

    /**
     * Records one review. For choice questions an answer (option ids) can be sent: a wrong one forces Again.
     *
     * @param  list<int>|null  $answer
     */
    public function review(RevisionSchedule $schedule, Rating $rating, int $durationMs, ?array $answer, User $user): ReviewOutcome
    {
        $question = null;
        $isCorrect = null;
        $applied = $rating;

        if (! $schedule->isFlashcard()) {
            $question = Question::withTrashed()->with('options')->findOrFail($schedule->question_id);
            $isCorrect = $this->check($question, $answer);
            if ($isCorrect === false) {
                $applied = Rating::Again;
            }
        } elseif ($answer !== null) {
            throw ValidationException::withMessages(['answer' => 'Answers are only checked for choice questions.']);
        }

        $schedule = DB::transaction(function () use ($schedule, $applied, $durationMs, $user) {
            $locked = RevisionSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            if ($locked->is_suspended) {
                throw new ConflictHttpException('This item is suspended. Unsuspend it to review it.');
            }

            $now = CarbonImmutable::now();
            $before = $locked->cardState();
            $result = $this->scheduler->schedule($before, $applied, $now, $user->desired_retention);

            $log = new RevisionLog;
            $log->user_id = $locked->user_id;
            $log->revision_schedule_id = $locked->id;
            $log->rating = $applied;
            $log->source = ReviewSource::Review;
            $log->state_before = $before->state;
            $log->stability_before = $before->stability;
            $log->stability_after = $result->stability;
            $log->difficulty_before = $before->difficulty;
            $log->difficulty_after = $result->difficulty;
            $log->retrievability = $result->retrievability;
            $log->elapsed_days = $result->elapsedDays;
            $log->scheduled_days = $result->scheduledDays;
            $log->duration_ms = $durationMs;
            $log->reviewed_at = $now;
            $log->save();

            $locked->state = $result->state;
            $locked->step = $result->step;
            $locked->stability = $result->stability;
            $locked->difficulty = $result->difficulty;
            $locked->due_at = $result->dueAt;
            $locked->last_reviewed_at = $now;
            $locked->reps = $result->reps;
            $locked->lapses = $result->lapses;
            $locked->save();

            return $locked;
        });

        return new ReviewOutcome($schedule, $applied, $rating, $isCorrect, $question);
    }

    /**
     * Suspend/unsuspend, or reset to a new item due now (its history stays in the logs).
     *
     * @param  array{is_suspended?: bool, reset?: bool}  $data
     */
    public function update(RevisionSchedule $schedule, array $data): RevisionSchedule
    {
        if (array_key_exists('is_suspended', $data)) {
            $schedule->is_suspended = $data['is_suspended'];
        }

        if ($data['reset'] ?? false) {
            $schedule->state = ScheduleState::New;
            $schedule->step = 0;
            $schedule->stability = null;
            $schedule->difficulty = null;
            $schedule->reps = 0;
            $schedule->lapses = 0;
            $schedule->last_reviewed_at = null;
            $schedule->due_at = now();
        }

        $schedule->save();

        return $schedule;
    }

    /**
     * @param  list<int>|null  $answer
     * @return bool|null null = not auto-checked
     */
    private function check(Question $question, ?array $answer): ?bool
    {
        if ($answer === null) {
            return null;
        }

        if (! $question->type->hasOptions()) {
            throw ValidationException::withMessages(['answer' => 'Answers are only checked for choice questions.']);
        }

        $optionIds = $question->options->pluck('id')->all();
        if (array_diff($answer, $optionIds) !== []) {
            throw ValidationException::withMessages(['answer' => 'The answer contains options of another question.']);
        }

        $correct = $question->options->where('is_correct', true)->pluck('id')->values()->all();

        return $this->grader->grade($question->type, $correct, $answer, null)['is_correct'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function newRow(User $user, ?int $flashcardId, ?int $questionId, ?int $topicId, \DateTimeInterface $now): array
    {
        return [
            'user_id' => $user->id,
            'flashcard_id' => $flashcardId,
            'question_id' => $questionId,
            'topic_id' => $topicId,
            'state' => ScheduleState::New->value,
            'step' => 0,
            'due_at' => $now,
            'reps' => 0,
            'lapses' => 0,
            'is_suspended' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
