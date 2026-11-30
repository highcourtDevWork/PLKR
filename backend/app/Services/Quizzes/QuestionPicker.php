<?php

namespace App\Services\Quizzes;

use App\Enums\QuestionStatus;
use App\Enums\QuizScope;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Chooses the questions of a new attempt: random approved questions the user can see, within a scope. */
class QuestionPicker
{
    /**
     * The topic ids (with subtopics) of a scope, or null if the scope doesn't exist or isn't visible.
     *
     * @return Collection<int, int>|null
     */
    public function topicIds(User $user, QuizScope $scope, int $id): ?Collection
    {
        /** @var Model|null $root */
        $root = match ($scope) {
            QuizScope::Topic => Topic::find($id),
            QuizScope::Module => Module::find($id),
            QuizScope::LearningPath => LearningPath::find($id),
        };
        if (! $root || Gate::forUser($user)->denies('view', $root)) {
            return null;
        }

        $topics = match ($scope) {
            QuizScope::Topic => Topic::where('id', $id)->orWhere('parent_id', $id),
            QuizScope::Module => Topic::where('module_id', $id),
            QuizScope::LearningPath => Topic::whereHas('module', fn ($q) => $q->where('learning_path_id', $id)),
        };

        return $topics->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $topicIds
     * @param  array{difficulty_min?: int|null, difficulty_max?: int|null, types?: list<string>|null}  $criteria
     * @return Collection<int, int> question ids in random order, at most $count
     */
    public function pick(User $user, Collection $topicIds, int $count, array $criteria): Collection
    {
        return Question::visibleTo($user)
            ->whereIn('topic_id', $topicIds)
            ->where('status', QuestionStatus::Approved)
            ->when($criteria['difficulty_min'] ?? null, fn ($q, int $min) => $q->where('difficulty', '>=', $min))
            ->when($criteria['difficulty_max'] ?? null, fn ($q, int $max) => $q->where('difficulty', '<=', $max))
            ->when($criteria['types'] ?? null, fn ($q, array $types) => $q->whereIn('type', $types))
            ->inRandomOrder()
            ->limit($count)
            ->pluck('id');
    }
}
