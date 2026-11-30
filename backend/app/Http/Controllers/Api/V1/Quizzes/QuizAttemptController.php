<?php

namespace App\Http\Controllers\Api\V1\Quizzes;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Quizzes\SaveAnswerRequest;
use App\Http\Requests\V1\Quizzes\StartAttemptRequest;
use App\Http\Resources\V1\Quizzes\QuizAttemptDetailResource;
use App\Http\Resources\V1\Quizzes\QuizAttemptResource;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\UserAnswer;
use App\Services\Quizzes\QuizAttemptService;
use App\Services\Quizzes\ScopeTitles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class QuizAttemptController extends Controller
{
    public function __construct(
        private QuizAttemptService $attempts,
        private ScopeTitles $scopeTitles,
    ) {}

    /** History, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $attempts = QueryBuilder::for(QuizAttempt::where('user_id', $request->user()->id))
            ->allowedFilters(AllowedFilter::exact('status'), AllowedFilter::exact('quiz_id'))
            ->allowedSorts('started_at', 'submitted_at')
            ->defaultSort('-started_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();
        $this->scopeTitles->attach($attempts->getCollection());

        return QuizAttemptResource::collection($attempts);
    }

    public function store(StartAttemptRequest $request): JsonResponse
    {
        $attempt = $this->attempts->start($request->user(), $request->settings(), $request->quiz());

        return $this->detail($attempt)->response()->setStatusCode(201);
    }

    /** Opening an attempt whose time is up submits it first. */
    public function show(QuizAttempt $attempt): QuizAttemptDetailResource
    {
        Gate::authorize('view', $attempt);
        $this->attempts->expireIfDue($attempt);

        return $this->detail($attempt);
    }

    public function submit(QuizAttempt $attempt): QuizAttemptDetailResource
    {
        Gate::authorize('update', $attempt);
        if (! $this->attempts->expireIfDue($attempt)) {
            $this->attempts->submit($attempt);
        }

        return $this->detail($attempt);
    }

    /** Autosave of one answer. 409 once the attempt is submitted or its time is up. */
    public function saveAnswer(SaveAnswerRequest $request, QuizAttempt $attempt, Question $question): JsonResponse
    {
        $answer = $this->answerOf($attempt, $question);
        $answer = $this->attempts->saveAnswer($attempt, $answer, $request->selectedOptionIds(), $request->validated('answer_text'));

        return response()->json(['data' => [
            'question_id' => $answer->question_id,
            'selected_option_ids' => $answer->selected_option_ids ?? [],
            'answer_text' => $answer->answer_text,
            'answered_at' => $answer->answered_at?->toIso8601ZuluString(),
        ]]);
    }

    /** Score your own written answer after submitting: 0 (wrong), 0.5 (partly right) or 1 (right). */
    public function selfGrade(Request $request, QuizAttempt $attempt, Question $question): QuizAttemptDetailResource
    {
        $score = (float) $request->validate(['score' => ['required', 'numeric', Rule::in([0, 0.5, 1])]])['score'];
        $this->attempts->selfGrade($attempt, $this->answerOf($attempt, $question), $score);

        return $this->detail($attempt);
    }

    private function answerOf(QuizAttempt $attempt, Question $question): UserAnswer
    {
        Gate::authorize('update', $attempt);

        return $attempt->answers()->where('question_id', $question->id)->firstOrFail();
    }

    private function detail(QuizAttempt $attempt): QuizAttemptDetailResource
    {
        $attempt->load('answers.question.options');
        $this->scopeTitles->attach(collect([$attempt]));

        return new QuizAttemptDetailResource($attempt);
    }
}
