<?php

namespace App\Http\Resources\V1\Weekend;

use App\Models\QuizAttempt;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTopic;
use App\Services\Weekend\WeekCalendar;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A weekly plan. `topics` is present on the detail (WeeklyPlanner::withDetails); `learning_paths`
 * when the controller attached the focus paths' titles.
 *
 * @mixin WeeklyPlan
 */
class WeeklyPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            ...WeekCalendar::forPlan($this->resource, $request->user())->toArray(),
            'status' => $this->status,
            'learning_paths' => $this->whenHas('learning_paths'),
            'topic_count' => $this->whenCounted('planTopics'),
            'topics' => $this->whenLoaded('planTopics', fn () => $this->planTopics->map(fn (WeeklyPlanTopic $pt) => [
                'id' => $pt->id,
                'topic_id' => $pt->topic_id,
                'title' => $pt->topic?->title,
                'summary' => $pt->topic?->summary,
                'estimated_minutes' => $pt->topic?->estimated_minutes,
                'module' => $pt->topic?->module ? ['id' => $pt->topic->module->id, 'title' => $pt->topic->module->title] : null,
                'learning_path' => $pt->topic?->module?->learningPath
                    ? ['id' => $pt->topic->module->learningPath->id, 'title' => $pt->topic->module->learningPath->title]
                    : null,
                'is_deleted' => $pt->topic === null || $pt->topic->trashed(),
                'day' => $pt->day,
                'reason' => $pt->reason,
                'status' => $pt->getAttribute('progress_status'),
                'question_count' => $pt->getAttribute('question_count'),
            ])->values()),
            'assessment' => $this->whenLoaded('assessmentAttempt', fn () => $this->assessment($this->assessmentAttempt)),
            'report' => $this->report,
            'coach_summary' => $this->coach_summary,
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function assessment(?QuizAttempt $attempt): ?array
    {
        if (! $attempt) {
            return null;
        }
        $max = $attempt->max_score !== null ? (float) $attempt->max_score : null;

        return [
            'attempt_id' => $attempt->id,
            'status' => $attempt->status,
            'question_count' => $attempt->question_count,
            'correct_count' => $attempt->correct_count,
            'percentage' => $max ? round((float) $attempt->score / $max * 100, 1) : null,
            'expires_at' => $attempt->expires_at?->toIso8601ZuluString(),
        ];
    }
}
