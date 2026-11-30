<?php

namespace Database\Factories;

use App\Enums\QuizMode;
use App\Enums\QuizScope;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'scope_type' => QuizScope::Topic,
            'scope_id' => fn () => Topic::factory()->create()->id,
            'mode' => QuizMode::Practice,
            'question_count' => 5,
            'time_limit_seconds' => null,
            'config' => null,
        ];
    }
}
