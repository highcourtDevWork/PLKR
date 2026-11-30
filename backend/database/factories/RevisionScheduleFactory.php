<?php

namespace Database\Factories;

use App\Enums\ScheduleState;
use App\Models\Flashcard;
use App\Models\Question;
use App\Models\RevisionSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a new flashcard schedule, due now. Use forItem() to schedule an existing card or question.
 *
 * @extends Factory<RevisionSchedule>
 */
class RevisionScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'flashcard_id' => fn (array $attributes) => Flashcard::factory()->state(['user_id' => $attributes['user_id']]),
            'question_id' => null,
            'topic_id' => fn (array $attributes) => Flashcard::find($attributes['flashcard_id'])?->topic_id,
            'state' => ScheduleState::New,
            'due_at' => now(),
        ];
    }

    public function forItem(Flashcard|Question $item): static
    {
        return $this->state([
            'flashcard_id' => $item instanceof Flashcard ? $item->id : null,
            'question_id' => $item instanceof Question ? $item->id : null,
            'topic_id' => $item->topic_id,
        ]);
    }

    /** A graduated item last reviewed $daysAgo days ago with stability $stability. */
    public function review(float $stability = 10, float $daysAgo = 10, float $difficulty = 5): static
    {
        return $this->state(fn () => [
            'state' => ScheduleState::Review,
            'stability' => $stability,
            'difficulty' => $difficulty,
            'last_reviewed_at' => now()->subSeconds((int) round($daysAgo * 86400)),
            'due_at' => now()->subSeconds((int) round(($daysAgo - $stability) * 86400)),
            'reps' => 3,
        ]);
    }

    public function learning(int $step = 0): static
    {
        return $this->state(fn () => [
            'state' => ScheduleState::Learning,
            'step' => $step,
            'stability' => 3.173,
            'difficulty' => 5.28,
            'last_reviewed_at' => now()->subMinutes(15),
            'due_at' => now()->subMinutes(5),
            'reps' => 1,
        ]);
    }
}
