<?php

namespace App\Http\Controllers\Api\V1\Quizzes;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Ai\AiGenerationResource;
use App\Models\AiGeneration;
use App\Models\QuizAttempt;
use App\Services\Ai\GenerationService;
use App\Services\Quizzes\QuizAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AiGradeController extends Controller
{
    /**
     * Queues AI grading of the attempt's written answers that wait for a grade. 202 with the generation;
     * when it succeeds, refetch the attempt.
     */
    public function __invoke(Request $request, QuizAttempt $attempt, QuizAttemptService $attempts, GenerationService $generations): JsonResponse
    {
        Gate::authorize('update', $attempt);
        $attempts->expireIfDue($attempt);

        if ($attempt->isInProgress()) {
            throw new ConflictHttpException('Submit the quiz before grading your answers.');
        }
        if ($attempts->ungradedOpenAnswers($attempt)->isEmpty()) {
            throw new ConflictHttpException('No written answers are waiting for a grade.');
        }
        $running = AiGeneration::where('user_id', $attempt->user_id)
            ->where('kind', AiGenerationKind::Evaluation)
            ->where('subject_type', 'quiz_attempt')
            ->where('subject_id', $attempt->id)
            ->whereIn('status', [AiGenerationStatus::Queued, AiGenerationStatus::Running])
            ->exists();
        if ($running) {
            throw new ConflictHttpException('These answers are already being graded.');
        }

        $generation = $generations->requestEvaluation($request->user(), $attempt);

        return (new AiGenerationResource($generation->refresh()->load('topic:id,title')))->response()->setStatusCode(202);
    }
}
