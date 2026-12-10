<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'timezone' => $this->timezone,
            'desired_retention' => $this->desired_retention,
            'daily_new_limit' => $this->daily_new_limit,
            'daily_review_limit' => $this->daily_review_limit,
            'ai_use_notes_context' => $this->ai_use_notes_context,
            'study_weekdays' => $this->studyWeekdays(),
            'study_minutes_per_day' => $this->study_minutes_per_day,
            'settings' => $this->settings ?? (object) [],
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
