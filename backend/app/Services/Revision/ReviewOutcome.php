<?php

namespace App\Services\Revision;

use App\Enums\Rating;
use App\Models\Question;
use App\Models\RevisionSchedule;

/**
 * The result of one review. $question (with options) is set for question schedules: its answers are
 * revealed only now. $isCorrect is null when nothing was auto-checked (flashcards, open questions, no answer).
 */
final readonly class ReviewOutcome
{
    public function __construct(
        public RevisionSchedule $schedule,
        public Rating $rating,
        public Rating $submittedRating,
        public ?bool $isCorrect,
        public ?Question $question,
    ) {}

    public function forcedAgain(): bool
    {
        return $this->rating !== $this->submittedRating;
    }
}
