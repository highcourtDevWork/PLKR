<?php

namespace Database\Factories;

use App\Enums\CodeLanguage;
use App\Models\CodeSolution;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CodeSolution>
 */
class CodeSolutionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => Topic::factory(),
            'title' => 'Two sum',
            'language' => CodeLanguage::JavaScript,
            'code' => "function twoSum(nums, target) {\n  return [];\n}",
        ];
    }
}
