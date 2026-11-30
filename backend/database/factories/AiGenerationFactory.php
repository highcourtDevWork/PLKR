<?php

namespace Database\Factories;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a succeeded notes generation without a topic.
 *
 * @extends Factory<AiGeneration>
 */
class AiGenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => AiGenerationKind::Notes,
            'topic_id' => null,
            'params' => ['prompt' => 'generate_notes/v1'],
            'status' => AiGenerationStatus::Succeeded,
            'output' => null,
            'provider' => 'fake',
            'model' => 'fake-model',
            'input_tokens' => 100,
            'output_tokens' => 50,
            'completed_at' => now(),
        ];
    }
}
