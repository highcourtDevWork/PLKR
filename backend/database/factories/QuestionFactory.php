<?php

namespace Database\Factories;

use App\Enums\QuestionCategory;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a single-choice question with 3 options, the first one correct.
 *
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => Topic::factory(),
            'type' => QuestionType::SingleChoice,
            'category' => QuestionCategory::Concept,
            'difficulty' => 2,
            'stem' => fake()->sentence(8).'?',
            'explanation' => fake()->sentence(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Question $question) {
            if (! $question->type->hasOptions()) {
                return;
            }
            $bodies = match ($question->type) {
                QuestionType::TrueFalse => ['True', 'False'],
                QuestionType::MultiChoice => ['Right answer', 'Also right', 'Wrong answer'],
                default => ['Right answer', 'Wrong answer', 'Also wrong'],
            };
            foreach ($bodies as $i => $body) {
                $correct = $question->type === QuestionType::MultiChoice ? $i < 2 : $i === 0;
                $question->options()->save(new QuestionOption(['body' => $body, 'is_correct' => $correct, 'position' => $i]));
            }
        });
    }

    public function system(): static
    {
        return $this->state(['user_id' => null]);
    }

    public function open(QuestionType $type = QuestionType::ShortAnswer): static
    {
        return $this->state(['type' => $type, 'expected_answer' => fake()->sentence()]);
    }
}
