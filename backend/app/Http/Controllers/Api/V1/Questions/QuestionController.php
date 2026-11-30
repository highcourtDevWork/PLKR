<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Enums\QuestionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Questions\QuestionRequest;
use App\Http\Resources\V1\Questions\QuestionResource;
use App\Models\Question;
use App\Services\Questions\QuestionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class QuestionController extends Controller
{
    public function __construct(private QuestionService $questions) {}

    /** Own questions plus the system bank. Archived and rejected questions are hidden unless filter[status] asks for them. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $base = Question::visibleTo($user)
            ->with(['topic:id,module_id,title', 'topic.module:id,learning_path_id', 'topic.module.learningPath:id,title', 'tags:id,name,slug'])
            ->withCount('options')
            ->when(! $request->has('filter.status'), fn (Builder $q) => $q->whereNotIn('status', [QuestionStatus::Archived, QuestionStatus::Rejected]));

        $questions = QueryBuilder::for($base)
            ->allowedFilters(
                AllowedFilter::exact('topic_id'),
                AllowedFilter::callback('module_id', fn (Builder $q, mixed $id) => $q->whereHas('topic', fn (Builder $t) => $t->where('module_id', $id))),
                AllowedFilter::callback('learning_path_id', fn (Builder $q, mixed $id) => $q->whereHas('topic.module', fn (Builder $m) => $m->where('learning_path_id', $id))),
                AllowedFilter::exact('type'),
                AllowedFilter::exact('category'),
                AllowedFilter::exact('difficulty'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('source'),
                AllowedFilter::exact('ai_generation_id'),
                AllowedFilter::callback('tag_id', fn (Builder $q, mixed $id) => $q->whereHas('tags', fn (Builder $t) => $t->whereKey($id))),
                AllowedFilter::callback('owner', fn (Builder $q, mixed $owner) => $owner === 'system'
                    ? $q->whereNull('questions.user_id')
                    : $q->where('questions.user_id', $user->id)),
                AllowedFilter::callback('q', fn (Builder $q, mixed $term) => $q->scopes(['search' => [(string) $term]])),
            )
            ->allowedIncludes('options') // the review screen shows answers without one request per question
            ->allowedSorts('created_at', 'updated_at', 'difficulty')
            ->defaultSort('-created_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return QuestionResource::collection($questions);
    }

    public function store(QuestionRequest $request): QuestionResource
    {
        return new QuestionResource($this->questions->create($request->user(), $request->validated()));
    }

    public function show(Question $question): QuestionResource
    {
        Gate::authorize('view', $question);

        return new QuestionResource($this->questions->loadForResponse($question));
    }

    public function update(QuestionRequest $request, Question $question): QuestionResource
    {
        return new QuestionResource($this->questions->update($question, $request->validated()));
    }

    public function destroy(Question $question): Response
    {
        Gate::authorize('delete', $question);
        $question->delete();

        return response()->noContent();
    }
}
