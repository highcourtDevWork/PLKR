<?php

namespace Database\Factories;

use App\Models\Diagram;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Diagram>
 */
class DiagramFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => Topic::factory(),
            'title' => fake()->sentence(3),
            'source' => "flowchart LR\n  A[Browser] --> B[Server]",
        ];
    }
}
