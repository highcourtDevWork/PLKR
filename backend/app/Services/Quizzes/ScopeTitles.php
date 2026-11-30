<?php

namespace App\Services\Quizzes;

use App\Enums\QuizScope;
use App\Models\LearningPath;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Topic;
use Illuminate\Support\Collection;

/**
 * Sets a `scope_title` attribute on quizzes and attempts (the topic, module or path they draw from),
 * with at most one query per scope type. A deleted scope gets null.
 */
class ScopeTitles
{
    /**
     * @param  Collection<int, Quiz>|Collection<int, QuizAttempt>  $models
     */
    public function attach(Collection $models): void
    {
        $titles = [];
        foreach ($models->groupBy(fn (Quiz|QuizAttempt $m) => $m->scope_type->value) as $type => $group) {
            $ids = $group->pluck('scope_id')->unique()->all();
            $titles[$type] = match (QuizScope::from($type)) {
                QuizScope::Topic => Topic::whereIn('id', $ids)->pluck('title', 'id'),
                QuizScope::Module => Module::whereIn('id', $ids)->pluck('title', 'id'),
                QuizScope::LearningPath => LearningPath::whereIn('id', $ids)->pluck('title', 'id'),
            };
        }

        $models->each(fn (Quiz|QuizAttempt $m) => $m->setAttribute('scope_title', $titles[$m->scope_type->value][$m->scope_id] ?? null));
    }
}
