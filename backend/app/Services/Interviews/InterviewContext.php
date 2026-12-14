<?php

namespace App\Services\Interviews;

use App\Enums\QuestionStatus;
use App\Enums\TopicStatus;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicProgress;
use Illuminate\Support\Collection;

/**
 * The material an interview draws on: top-level topics of the focus paths (topics the user has studied first)
 * and some approved bank questions on them. Chosen once when the session starts and kept in its settings, so the
 * interviewer works from the same list on every turn.
 */
class InterviewContext
{
    public const MAX_TOPICS = 40;

    public const MAX_BANK_QUESTIONS = 10;

    /**
     * @param  list<int>  $pathIds
     * @return array{topic_ids: list<int>, question_ids: list<int>}
     */
    public function choose(User $user, array $pathIds): array
    {
        if ($pathIds === []) {
            return ['topic_ids' => [], 'question_ids' => []];
        }

        $topics = Topic::query()
            ->select('topics.id')
            ->join('modules', 'modules.id', '=', 'topics.module_id')
            ->whereNull('modules.deleted_at')
            ->whereIn('modules.learning_path_id', $pathIds)
            ->whereNull('topics.parent_id')
            ->orderBy('modules.position')
            ->orderBy('topics.position')
            ->pluck('topics.id');

        $studied = UserTopicProgress::where('user_id', $user->id)
            ->whereIn('topic_id', $topics)
            ->whereIn('status', [TopicStatus::InProgress, TopicStatus::Completed])
            ->pluck('topic_id')
            ->flip();
        [$first, $rest] = $topics->partition(fn (int $id) => $studied->has($id));
        $topicIds = $first->concat($rest)->take(self::MAX_TOPICS)->values();

        $questionIds = Question::visibleTo($user)
            ->where('status', QuestionStatus::Approved)
            ->whereIn('topic_id', Topic::whereIn('id', $topicIds)->orWhereIn('parent_id', $topicIds)->select('id'))
            ->inRandomOrder()
            ->limit(self::MAX_BANK_QUESTIONS)
            ->pluck('id');

        return ['topic_ids' => $topicIds->all(), 'question_ids' => $questionIds->all()];
    }

    /**
     * The chosen topics that still exist, for the prompt.
     *
     * @param  list<int>  $topicIds
     * @return Collection<int, array{id: int, title: string, module: string, path: string}>
     */
    public function topics(array $topicIds): Collection
    {
        if ($topicIds === []) {
            return collect();
        }

        return Topic::with('module.learningPath')
            ->whereIn('id', $topicIds)
            ->get()
            ->sortBy(fn (Topic $t) => array_search($t->id, $topicIds, true))
            ->map(fn (Topic $t) => ['id' => $t->id, 'title' => $t->title, 'module' => $t->module->title, 'path' => $t->module->learningPath->title])
            ->values();
    }

    /**
     * The chosen bank questions that are still visible and approved, mapped to their top-level topic.
     *
     * @param  list<int>  $questionIds
     * @return Collection<int, array{id: int, topic_id: int, question: string}>
     */
    public function bankQuestions(User $user, array $questionIds): Collection
    {
        if ($questionIds === []) {
            return collect();
        }

        return Question::visibleTo($user)
            ->with('topic:id,parent_id')
            ->where('status', QuestionStatus::Approved)
            ->whereIn('questions.id', $questionIds)
            ->get(['questions.id', 'questions.topic_id', 'questions.stem'])
            ->map(fn (Question $q) => ['id' => $q->id, 'topic_id' => $q->topic->parent_id ?? $q->topic_id, 'question' => $q->stem])
            ->values();
    }
}
