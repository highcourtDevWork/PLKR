<?php

namespace App\Services\Weekend;

use App\Enums\AttemptStatus;
use App\Enums\PlanDay;
use App\Enums\TopicStatus;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTopic;
use Illuminate\Support\Facades\DB;

/**
 * The end-of-week report: what was completed, the weekly assessment, practice during the week,
 * accuracy per planned topic, weak topics and rule-based recommendations for next weekend.
 */
class WeeklyReportBuilder
{
    public function __construct(private WeeklyPlanner $planner) {}

    /**
     * @return array<string, mixed>
     */
    public function build(WeeklyPlan $plan, User $user): array
    {
        $calendar = WeekCalendar::forPlan($plan, $user);
        $this->planner->withDetails($plan, $user);
        $planTopics = $plan->planTopics;
        $parentOf = $this->planner->withSubtopics($planTopics->pluck('topic_id'));

        // Graded answers this week (any quiz) on the planned topics and their subtopics.
        $accuracy = [];
        if ($parentOf->isNotEmpty()) {
            $rows = DB::table('user_answers')
                ->join('quiz_attempts', 'quiz_attempts.id', '=', 'user_answers.quiz_attempt_id')
                ->join('questions', 'questions.id', '=', 'user_answers.question_id')
                ->where('quiz_attempts.user_id', $user->id)
                ->whereBetween('quiz_attempts.submitted_at', [$calendar->startUtc(), $calendar->endUtc()])
                ->whereNotNull('user_answers.score')
                ->whereIn('questions.topic_id', $parentOf->keys())
                ->groupBy('questions.topic_id')
                ->selectRaw('questions.topic_id, SUM(user_answers.score) AS score_sum, COUNT(*) AS answered')
                ->get();
            foreach ($rows as $row) {
                $parent = $parentOf[$row->topic_id];
                $accuracy[$parent] ??= ['score' => 0.0, 'answered' => 0];
                $accuracy[$parent]['score'] += (float) $row->score_sum;
                $accuracy[$parent]['answered'] += (int) $row->answered;
            }
        }

        $reviews = DB::table('revision_logs')
            ->where('user_id', $user->id)
            ->where('reviewed_at', '>=', $calendar->startUtc())
            ->where('reviewed_at', '<', $calendar->endUtc())
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(rating = 1), 0) AS again')
            ->first();

        $topics = $planTopics->map(function (WeeklyPlanTopic $pt) use ($accuracy) {
            $a = $accuracy[$pt->topic_id] ?? null;

            return [
                'topic_id' => $pt->topic_id,
                'title' => $pt->topic?->title,
                'day' => $pt->day->value,
                'reason' => $pt->reason->value,
                'completed' => $pt->getAttribute('progress_status') === TopicStatus::Completed,
                'answered' => $a['answered'] ?? 0,
                'accuracy' => $a ? round($a['score'] / $a['answered'], 4) : null,
                'question_count' => (int) $pt->getAttribute('question_count'),
            ];
        })->values()->all();

        $weak = collect($topics)
            ->filter(fn (array $t) => $t['accuracy'] !== null && $t['accuracy'] < WeakTopics::ACCURACY_THRESHOLD)
            ->sortBy('accuracy')
            ->map(fn (array $t) => ['topic_id' => $t['topic_id'], 'title' => $t['title'], 'accuracy' => $t['accuracy']])
            ->values()
            ->all();

        $assessment = $this->assessment($plan->assessmentAttempt);
        $previous = $user->weeklyPlans()
            ->whereDate('week_start', '<', $calendar->weekStart())
            ->orderByDesc('week_start')
            ->value('report');
        $previousScore = is_array($previous) ? ($previous['assessment']['score_percent'] ?? null) : null;

        return [
            'week_start' => $calendar->weekStart(),
            'topics_planned' => count($topics),
            'topics_completed' => count(array_filter($topics, fn (array $t) => $t['completed'])),
            'assessment' => $assessment,
            'previous_score_percent' => $previousScore,
            'reviews' => ['count' => (int) ($reviews->total ?? 0), 'again' => (int) ($reviews->again ?? 0)],
            'answers' => array_sum(array_column($topics, 'answered')),
            'topics' => $topics,
            'weak_topics' => $weak,
            'recommendations' => $this->recommendations($topics, $weak, $assessment),
        ];
    }

    /**
     * @return array{attempt_id: int, status: string, score_percent: int|null, correct_count: int|null, question_count: int}|null
     */
    private function assessment(?QuizAttempt $attempt): ?array
    {
        if (! $attempt || $attempt->status === AttemptStatus::InProgress) {
            return null;
        }
        $max = (float) $attempt->max_score;

        return [
            'attempt_id' => $attempt->id,
            'status' => $attempt->status->value,
            'score_percent' => $max > 0 ? (int) round((float) $attempt->score / $max * 100) : null,
            'correct_count' => $attempt->correct_count,
            'question_count' => $attempt->question_count,
        ];
    }

    /**
     * @param  list<array{topic_id: int, title: string|null, day: string, completed: bool, question_count: int}>  $topics
     * @param  list<array{topic_id: int, title: string|null, accuracy: float}>  $weak
     * @param  array<string, mixed>|null  $assessment
     * @return list<array{type: string, topic_id: int|null, text: string}>
     */
    private function recommendations(array $topics, array $weak, ?array $assessment): array
    {
        $out = [];
        foreach ($topics as $t) {
            if ($t['day'] === PlanDay::Learn->value && ! $t['completed']) {
                $out[] = ['type' => 'carry_over', 'topic_id' => $t['topic_id'], 'text' => "Finish “{$t['title']}” next weekend. It comes first in your next plan when you choose its path again."];
            }
        }
        foreach ($weak as $w) {
            $percent = (int) round($w['accuracy'] * 100);
            $out[] = ['type' => 'revise', 'topic_id' => $w['topic_id'], 'text' => "Revise “{$w['title']}” ({$percent}% correct this week) and add its questions to your revision queue."];
        }
        foreach ($topics as $t) {
            if ($t['question_count'] === 0) {
                $out[] = ['type' => 'add_questions', 'topic_id' => $t['topic_id'], 'text' => "“{$t['title']}” has no questions yet. Write a few or generate them, so the assessment can test it."];
            }
        }
        if ($assessment === null) {
            $out[] = ['type' => 'take_assessment', 'topic_id' => null, 'text' => 'Take the weekly assessment next time: it is how you measure progress week by week.'];
        }
        if ($out === []) {
            $out[] = ['type' => 'keep_going', 'topic_id' => null, 'text' => 'Strong week: everything planned is done and your accuracy is good. Keep the same pace next weekend.'];
        }

        return $out;
    }
}
