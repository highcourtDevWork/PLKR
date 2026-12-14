<?php

namespace App\Services\Weekend;

use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Topics the user is struggling with, from recent practice: graded quiz answers and mock-interview answers
 * (score 0-10, counted as 0-1) with low accuracy, and revision items they forgot ("Again"). Subtopics count toward their top-level topic, which is what plans hold.
 */
class WeakTopics
{
    public const ACCURACY_THRESHOLD = 0.7;

    /**
     * @param  list<int>  $exclude  top-level topic ids to leave out
     * @return list<array{topic_id: int, accuracy: float|null, answered: int, lapses: int}> weakest first
     */
    public function find(User $user, CarbonInterface $since, int $limit, array $exclude = []): array
    {
        $answers = DB::table('user_answers')
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'user_answers.quiz_attempt_id')
            ->join('questions', 'questions.id', '=', 'user_answers.question_id')
            ->where('quiz_attempts.user_id', $user->id)
            ->where('quiz_attempts.submitted_at', '>=', $since)
            ->whereNotNull('user_answers.score')
            ->groupBy('questions.topic_id')
            ->selectRaw('questions.topic_id, SUM(user_answers.score) AS score_sum, COUNT(*) AS answered')
            ->get()
            ->concat(DB::table('interview_responses')
                ->join('interview_sessions', 'interview_sessions.id', '=', 'interview_responses.interview_session_id')
                ->where('interview_sessions.user_id', $user->id)
                ->where('interview_responses.answered_at', '>=', $since)
                ->whereNotNull('interview_responses.score')
                ->whereNotNull('interview_responses.topic_id')
                ->groupBy('interview_responses.topic_id')
                ->selectRaw('interview_responses.topic_id, SUM(interview_responses.score) / 10 AS score_sum, COUNT(*) AS answered')
                ->get());

        $lapses = DB::table('revision_logs')
            ->join('revision_schedules', 'revision_schedules.id', '=', 'revision_logs.revision_schedule_id')
            ->where('revision_logs.user_id', $user->id)
            ->where('revision_logs.reviewed_at', '>=', $since)
            ->where('revision_logs.rating', 1)
            ->whereNotNull('revision_schedules.topic_id')
            ->groupBy('revision_schedules.topic_id')
            ->selectRaw('revision_schedules.topic_id, COUNT(*) AS lapses')
            ->pluck('lapses', 'topic_id');

        $topicIds = $answers->pluck('topic_id')->merge($lapses->keys())->unique()->values()->all();
        if ($topicIds === []) {
            return [];
        }

        // Live topics on paths the user can still see, mapped to their top-level topic.
        $topLevel = Topic::whereIn('id', $topicIds)
            ->whereHas('module.learningPath', fn (Builder $q) => $q->visibleTo($user))
            ->pluck('parent_id', 'id')
            ->map(fn (?int $parent, int $id) => $parent ?? $id);

        /** @var array<int, array{score: float, answered: int, lapses: int}> $stats */
        $stats = [];
        foreach ($answers as $row) {
            $id = $topLevel[$row->topic_id] ?? null;
            if ($id === null) {
                continue;
            }
            $stats[$id] ??= ['score' => 0.0, 'answered' => 0, 'lapses' => 0];
            $stats[$id]['score'] += (float) $row->score_sum;
            $stats[$id]['answered'] += (int) $row->answered;
        }
        foreach ($lapses as $topicId => $count) {
            $id = $topLevel[$topicId] ?? null;
            if ($id === null) {
                continue;
            }
            $stats[$id] ??= ['score' => 0.0, 'answered' => 0, 'lapses' => 0];
            $stats[$id]['lapses'] += (int) $count;
        }

        $weak = [];
        foreach ($stats as $id => $s) {
            if (in_array($id, $exclude, true)) {
                continue;
            }
            $accuracy = $s['answered'] > 0 ? $s['score'] / $s['answered'] : null;
            $lowAccuracy = $s['answered'] >= 2 && $accuracy < self::ACCURACY_THRESHOLD;
            if (! $lowAccuracy && $s['lapses'] < 2) {
                continue;
            }
            $weak[] = [
                'topic_id' => $id,
                'accuracy' => $accuracy === null ? null : round($accuracy, 4),
                'answered' => $s['answered'],
                'lapses' => $s['lapses'],
                'weight' => (1 - ($accuracy ?? 1)) * $s['answered'] + $s['lapses'],
            ];
        }

        usort($weak, fn (array $a, array $b) => [$b['weight'], $a['topic_id']] <=> [$a['weight'], $b['topic_id']]);

        return array_map(fn (array $w) => [
            'topic_id' => $w['topic_id'],
            'accuracy' => $w['accuracy'],
            'answered' => $w['answered'],
            'lapses' => $w['lapses'],
        ], array_slice($weak, 0, $limit));
    }
}
