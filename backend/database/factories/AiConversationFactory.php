<?php

namespace Database\Factories;

use App\Enums\AiPurpose;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiConversation>
 */
class AiConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'purpose' => AiPurpose::Assistant,
            'title' => fake()->sentence(4),
            'context_type' => null,
            'context_id' => null,
            'provider' => 'fake',
            'model' => 'fake-model',
        ];
    }
}
