<?php

namespace Database\Factories;

use App\Enums\InterviewStatus;
use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterviewSession>
 */
class InterviewSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'track' => InterviewTrack::Php,
            'seniority' => Seniority::Mid,
            'settings' => ['question_count' => 5, 'follow_up_depth' => 2, 'duration_minutes' => 30, 'include_coding' => false, 'learning_path_ids' => []],
            'status' => InterviewStatus::InProgress,
            'started_at' => now(),
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
