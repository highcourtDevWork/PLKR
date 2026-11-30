<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\QuestionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Notes\NoteResource;
use App\Models\Note;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Global search (⌘K): a few top results per group. Notes and questions use their FULLTEXT index
 * (own notes; own and system questions, not archived); topics match on title among the visible paths.
 */
class SearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:100']])['q'];
        $user = $request->user();

        $notes = Note::query()
            ->where('user_id', $user->id)
            ->select(['id', 'topic_id', 'title', 'kind', 'is_pinned', 'source', 'created_at', 'updated_at'])
            ->selectRaw('SUBSTRING(body, 1, 160) AS excerpt')
            ->search($q)
            ->limit(self::PER_GROUP)
            ->get();

        $questions = Question::visibleTo($user)
            ->where('status', '!=', QuestionStatus::Archived)
            ->select(['id', 'topic_id', 'type', 'difficulty'])
            ->selectRaw('SUBSTRING(stem, 1, 160) AS excerpt')
            ->search($q)
            ->limit(self::PER_GROUP)
            ->get();

        $topics = Topic::query()
            ->whereLike('title', Note::containsPattern($q))
            ->whereHas('module.learningPath', fn (Builder $path) => $path->visibleTo($user))
            ->with(['module:id,learning_path_id', 'module.learningPath:id,title'])
            ->orderBy('title')
            ->limit(self::PER_GROUP)
            ->get(['id', 'module_id', 'title']);

        return response()->json(['data' => [
            'notes' => NoteResource::collection($notes),
            'questions' => $questions->map(fn (Question $question) => [
                'id' => $question->id,
                'type' => $question->type,
                'difficulty' => $question->difficulty,
                'excerpt' => $question->getAttribute('excerpt'),
            ]),
            'topics' => $topics->map(fn (Topic $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'learning_path' => ['id' => $t->module->learningPath->id, 'title' => $t->module->learningPath->title],
            ]),
        ]]);
    }
}
