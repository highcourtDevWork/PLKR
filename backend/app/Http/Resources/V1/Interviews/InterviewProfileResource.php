<?php

namespace App\Http\Resources\V1\Interviews;

use App\Models\InterviewProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InterviewProfile
 */
class InterviewProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'track' => $this->track,
            'track_label' => $this->track->label(),
            'seniority' => $this->seniority,
            'target_date' => $this->target_date?->toDateString(),
            'settings' => $this->settings,
            'sessions_count' => $this->whenCounted('sessions'),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
