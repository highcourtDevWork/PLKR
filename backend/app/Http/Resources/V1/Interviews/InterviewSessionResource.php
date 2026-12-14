<?php

namespace App\Http\Resources\V1\Interviews;

use App\Enums\InterviewStatus;
use App\Models\InterviewResponse;
use App\Models\InterviewSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A mock interview. `turns` is present on the detail. Scores and feedback are hidden until the report is written,
 * as in a real interview; `current_turn_id` is the prompt waiting for an answer.
 *
 * @mixin InterviewSession
 */
class InterviewSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $completed = $this->status === InterviewStatus::Completed;
        $settings = $this->settings;

        return [
            'id' => $this->id,
            'track' => $this->track,
            'track_label' => $this->track->label(),
            'seniority' => $this->seniority,
            'status' => $this->status,
            'profile' => $this->whenLoaded('profile', fn () => $this->profile ? ['id' => $this->profile->id, 'name' => $this->profile->name] : null),
            'settings' => [
                'question_count' => $settings['question_count'],
                'follow_up_depth' => $settings['follow_up_depth'],
                'duration_minutes' => $settings['duration_minutes'],
                'include_coding' => $settings['include_coding'],
                'learning_path_ids' => $settings['learning_path_ids'],
            ],
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'server_now' => now()->toIso8601ZuluString(),
            'overall_score' => $this->overall_score !== null ? (float) $this->overall_score : null,
            'report' => $completed ? $this->report : null,
            'current_turn_id' => $this->whenLoaded('responses', fn () => $this->isInProgress() ? $this->responses->last(fn (InterviewResponse $r) => ! $r->isAnswered())?->id : null),
            'turns' => $this->whenLoaded('responses', fn () => $this->responses->map(fn (InterviewResponse $r) => [
                'id' => $r->id,
                'position' => $r->position,
                'kind' => $r->kind,
                'prompt' => $r->prompt,
                'is_coding' => $r->is_coding,
                'code_language' => $r->code_language,
                'answer_text' => $r->answer_text,
                'code' => $r->code,
                'time_complexity' => $r->stated_time_complexity,
                'space_complexity' => $r->stated_space_complexity,
                'answered_at' => $r->answered_at?->toIso8601ZuluString(),
                'topic' => $r->topic ? ['id' => $r->topic->id, 'title' => $r->topic->title] : null,
                'score' => $completed ? $r->score : null,
                'evaluation' => $completed ? $r->evaluation : null,
            ])->values()),
        ];
    }
}
