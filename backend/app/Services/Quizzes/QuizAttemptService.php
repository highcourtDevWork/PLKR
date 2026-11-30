<?php

namespace App\Services\Quizzes;

use App\Enums\AttemptStatus;
use App\Enums\GradedBy;
use App\Enums\QuizMode;
use App\Enums\QuizScope;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserAnswer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Runs quiz attempts. The server owns the clock: an attempt past expires_at (plus a short grace period)
 * accepts no more answers and is submitted the next time it is touched.
 */
class QuizAttemptService
{
    public function __construct(
        private QuestionPicker $picker,
        private AnswerGrader $grader,
    ) {}

    /**
     * @param  array{title?: string|null, scope_type: string, scope_id: int, mode: string, question_count: int,
     *               time_limit_seconds?: int|null, difficulty_min?: int|null, difficulty_max?: int|null, types?: list<string>|null}  $settings
     */
    public function start(User $user, array $settings, ?Quiz $quiz = null): QuizAttempt
    {
        $scope = QuizScope::from($settings['scope_type']);
        $mode = QuizMode::from($settings['mode']);
        $topicIds = $this->picker->topicIds($user, $scope, (int) $settings['scope_id']);
        if ($topicIds === null) {
            throw ValidationException::withMessages(['scope_id' => 'The selected scope is invalid.']);
        }

        $questionIds = $this->picker->pick($user, $topicIds, (int) $settings['question_count'], $settings);
        if ($questionIds->isEmpty()) {
            throw ValidationException::withMessages(['scope_id' => 'There are no approved questions in this scope that match the filters.']);
        }

        // Practice is always untimed.
        $limit = $mode === QuizMode::Assessment ? ($settings['time_limit_seconds'] ?? null) : null;

        return DB::transaction(function () use ($user, $quiz, $settings, $scope, $mode, $limit, $questionIds) {
            $attempt = new QuizAttempt;
            $attempt->user_id = $user->id;
            $attempt->quiz_id = $quiz?->id;
            $attempt->title = $quiz->title ?? ($settings['title'] ?? null) ?: 'Quick quiz';
            $attempt->scope_type = $scope;
            $attempt->scope_id = (int) $settings['scope_id'];
            $attempt->mode = $mode;
            $attempt->status = AttemptStatus::InProgress;
            $attempt->started_at = now();
            $attempt->expires_at = $limit ? now()->addSeconds($limit) : null;
            $attempt->question_count = $questionIds->count();
            $attempt->save();

            $now = now();
            UserAnswer::insert($questionIds->values()->map(fn (int $id, int $i) => [
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $id,
                'position' => $i,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            return $attempt;
        });
    }

    /**
     * @param  list<int>|null  $selectedOptionIds
     */
    public function saveAnswer(QuizAttempt $attempt, UserAnswer $answer, ?array $selectedOptionIds, ?string $answerText): UserAnswer
    {
        if ($this->expireIfDue($attempt)) {
            throw new ConflictHttpException('Time is up. The quiz was submitted.');
        }
        if (! $attempt->isInProgress()) {
            throw new ConflictHttpException('This quiz has already been submitted.');
        }

        $question = $answer->question;
        if ($question->type->hasOptions()) {
            $valid = $question->options()->pluck('id')->all();
            $selected = array_values(array_unique($selectedOptionIds ?? []));
            if (array_diff($selected, $valid) !== []) {
                throw ValidationException::withMessages(['selected_option_ids' => 'Choose from the options of this question.']);
            }
            if ($question->type->hasSingleAnswer() && count($selected) > 1) {
                throw ValidationException::withMessages(['selected_option_ids' => 'Choose one option.']);
            }
            $answer->selected_option_ids = $selected;
            $answer->answer_text = null;
            $answer->answered_at = $selected === [] ? null : now();
        } else {
            $answer->selected_option_ids = null;
            $answer->answer_text = $answerText;
            $answer->answered_at = trim((string) $answerText) === '' ? null : now();
        }
        $answer->save();

        return $answer;
    }

    /** Grades the objective answers. Open answers wait for self-grading unless they are empty. */
    public function submit(QuizAttempt $attempt, bool $timedOut = false): QuizAttempt
    {
        if (! $attempt->isInProgress()) {
            throw new ConflictHttpException('This quiz has already been submitted.');
        }

        return DB::transaction(function () use ($attempt, $timedOut) {
            $answers = $attempt->answers()->with('question.options')->get();

            foreach ($answers as $answer) {
                $question = $answer->question;
                $correct = $question->options->where('is_correct', true)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                $result = $this->grader->grade($question->type, $correct, $answer->selected_option_ids, $answer->answer_text);
                if ($result !== null) {
                    $answer->is_correct = $result['is_correct'];
                    $answer->score = (string) $result['score'];
                    $answer->graded_by = GradedBy::Auto;
                    $answer->save();
                }
            }

            $attempt->timed_out = $timedOut;
            $attempt->submitted_at = $timedOut && $attempt->expires_at ? $attempt->expires_at : now();
            $this->recalculate($attempt, $answers);

            return $attempt;
        });
    }

    public function selfGrade(QuizAttempt $attempt, UserAnswer $answer, float $score): UserAnswer
    {
        $this->expireIfDue($attempt);
        if ($attempt->isInProgress()) {
            throw new ConflictHttpException('Submit the quiz before grading your answers.');
        }
        if ($answer->question->type->hasOptions() || ! $answer->isAnswered()) {
            throw new ConflictHttpException('Only written answers are graded by you.');
        }

        return DB::transaction(function () use ($attempt, $answer, $score) {
            $result = $this->grader->selfGrade($score);
            $answer->is_correct = $result['is_correct'];
            $answer->score = (string) $result['score'];
            $answer->graded_by = GradedBy::Self;
            $answer->save();

            $this->recalculate($attempt, $attempt->answers()->get());

            return $answer;
        });
    }

    /**
     * Written answers of a submitted attempt that still wait for a grade (what AI grading works on).
     *
     * @return Collection<int, UserAnswer>
     */
    public function ungradedOpenAnswers(QuizAttempt $attempt): Collection
    {
        return $attempt->answers()
            ->with('question')
            ->whereNull('score')
            ->whereNotNull('answered_at')
            ->get()
            ->filter(fn (UserAnswer $a) => ! $a->question->type->hasOptions())
            ->values();
    }

    /**
     * Stores AI grades (graded_by ai, with feedback) and recalculates the score. An answer graded meanwhile
     * (e.g. self-graded while the job ran) keeps its grade. A later self-grade still overrides an AI grade.
     *
     * @param  array<int, array{score: float, feedback: string}>  $grades  keyed by user_answer id
     * @return list<int> the ids of the answers that were graded
     */
    public function applyAiGrades(QuizAttempt $attempt, array $grades): array
    {
        return DB::transaction(function () use ($attempt, $grades) {
            $answers = $attempt->answers()->lockForUpdate()->get();
            $graded = [];

            foreach ($answers as $answer) {
                if (! isset($grades[$answer->id]) || $answer->score !== null) {
                    continue;
                }
                $result = $this->grader->selfGrade($grades[$answer->id]['score']);
                $answer->is_correct = $result['is_correct'];
                $answer->score = (string) $result['score'];
                $answer->graded_by = GradedBy::Ai;
                $answer->ai_feedback = $grades[$answer->id]['feedback'];
                $answer->save();
                $graded[] = $answer->id;
            }

            $this->recalculate($attempt, $answers);

            return $graded;
        });
    }

    /** Submits an attempt whose time is up. Returns true when it did. */
    public function expireIfDue(QuizAttempt $attempt): bool
    {
        if (! $attempt->hasExpired()) {
            return false;
        }
        $this->submit($attempt, timedOut: true);

        return true;
    }

    /**
     * Score = sum of graded answers; graded when every answer has a score.
     *
     * @param  iterable<UserAnswer>  $answers
     */
    private function recalculate(QuizAttempt $attempt, iterable $answers): void
    {
        $score = 0.0;
        $correct = 0;
        $pending = 0;
        foreach ($answers as $answer) {
            if ($answer->score === null) {
                $pending++;

                continue;
            }
            $score += (float) $answer->score;
            $correct += $answer->is_correct ? 1 : 0;
        }

        $attempt->score = (string) $score;
        $attempt->max_score = (string) $attempt->question_count;
        $attempt->correct_count = $correct;
        $attempt->status = $pending > 0 ? AttemptStatus::Submitted : AttemptStatus::Graded;
        $attempt->save();
    }
}
