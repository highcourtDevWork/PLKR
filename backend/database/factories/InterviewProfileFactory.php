<?php

namespace Database\Factories;

use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use App\Models\InterviewProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterviewProfile>
 */
class InterviewProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Laravel backend role',
            'track' => InterviewTrack::Laravel,
            'seniority' => Seniority::Mid,
            'target_date' => null,
            'settings' => ['question_count' => 5, 'follow_up_depth' => 2, 'duration_minutes' => 30, 'include_coding' => false, 'learning_path_ids' => []],
        ];
    }
}
