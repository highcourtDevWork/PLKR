<?php

namespace Database\Factories;

use App\Models\Flashcard;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Flashcard>
 */
class FlashcardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => Topic::factory(),
            'note_id' => null,
            'front' => fake()->sentence(6).'?',
            'back' => fake()->sentence(),
            'hint' => null,
        ];
    }

    public function system(): static
    {
        return $this->state(['user_id' => null]);
    }
}
