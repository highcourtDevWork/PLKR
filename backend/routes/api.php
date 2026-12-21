<?php

use App\Http\Controllers\Api\V1\Ai\ConversationController;
use App\Http\Controllers\Api\V1\Ai\ExplainController;
use App\Http\Controllers\Api\V1\Ai\GenerationController;
use App\Http\Controllers\Api\V1\Ai\MessageController;
use App\Http\Controllers\Api\V1\Ai\UsageController;
use App\Http\Controllers\Api\V1\English\PracticePromptController;
use App\Http\Controllers\Api\V1\English\PracticeSubmissionController;
use App\Http\Controllers\Api\V1\English\VocabularyController;
use App\Http\Controllers\Api\V1\Interviews\InterviewProfileController;
use App\Http\Controllers\Api\V1\Interviews\InterviewSessionController;
use App\Http\Controllers\Api\V1\LearningPaths\LearningPathController;
use App\Http\Controllers\Api\V1\LearningPaths\ModuleController;
use App\Http\Controllers\Api\V1\LearningPaths\ResourceController;
use App\Http\Controllers\Api\V1\LearningPaths\TopicController;
use App\Http\Controllers\Api\V1\LearningPaths\TopicProgressController;
use App\Http\Controllers\Api\V1\Me\MeController;
use App\Http\Controllers\Api\V1\Me\SettingsController;
use App\Http\Controllers\Api\V1\Notes\NoteController;
use App\Http\Controllers\Api\V1\Notes\TagController;
use App\Http\Controllers\Api\V1\Questions\QuestionController;
use App\Http\Controllers\Api\V1\Questions\QuestionReviewController;
use App\Http\Controllers\Api\V1\Quizzes\AiGradeController;
use App\Http\Controllers\Api\V1\Quizzes\QuizAttemptController;
use App\Http\Controllers\Api\V1\Quizzes\QuizController;
use App\Http\Controllers\Api\V1\Revision\EnrollmentController;
use App\Http\Controllers\Api\V1\Revision\FlashcardController;
use App\Http\Controllers\Api\V1\Revision\RevisionController;
use App\Http\Controllers\Api\V1\Revision\RevisionLogController;
use App\Http\Controllers\Api\V1\Revision\ScheduleController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\Weekend\WeeklyPlanController;
use App\Http\Controllers\Api\V1\Workspace\CodeSolutionController;
use App\Http\Controllers\Api\V1\Workspace\DiagramController;
use Illuminate\Support\Facades\Route;

// Auth endpoints (login, logout, register, password reset/update, profile) are registered by Fortify under /api/v1/auth.

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('me', [MeController::class, 'show']);
    Route::delete('me', [MeController::class, 'destroy']);
    Route::patch('me/settings', [SettingsController::class, 'update']);

    // Learning paths → modules → topics → resources (docs/api/learning-paths.md)
    Route::post('learning-paths/reorder', [LearningPathController::class, 'reorder']);
    Route::apiResource('learning-paths', LearningPathController::class)
        ->parameters(['learning-paths' => 'learningPath'])
        ->except('update');
    Route::patch('learning-paths/{learningPath}', [LearningPathController::class, 'update']); // PATCH only, like every other update

    Route::post('learning-paths/{learningPath}/modules', [ModuleController::class, 'store']);
    Route::post('learning-paths/{learningPath}/modules/reorder', [ModuleController::class, 'reorder']);
    Route::patch('modules/{module}', [ModuleController::class, 'update']);
    Route::delete('modules/{module}', [ModuleController::class, 'destroy']);

    Route::post('modules/{module}/topics', [TopicController::class, 'store']);
    Route::post('modules/{module}/topics/reorder', [TopicController::class, 'reorder']);
    Route::get('topics/{topic}', [TopicController::class, 'show']);
    Route::patch('topics/{topic}', [TopicController::class, 'update']);
    Route::delete('topics/{topic}', [TopicController::class, 'destroy']);
    Route::put('topics/{topic}/progress', [TopicProgressController::class, 'update']);

    Route::get('topics/{topic}/resources', [ResourceController::class, 'index']);
    Route::post('topics/{topic}/resources', [ResourceController::class, 'store']);
    Route::patch('resources/{resource}', [ResourceController::class, 'update']);
    Route::delete('resources/{resource}', [ResourceController::class, 'destroy']);

    // Topic workspace: Diagram and Code tabs (docs/api/workspace.md)
    Route::get('topics/{topic}/diagrams', [DiagramController::class, 'index']);
    Route::post('topics/{topic}/diagrams', [DiagramController::class, 'store']);
    Route::patch('diagrams/{diagram}', [DiagramController::class, 'update']);
    Route::delete('diagrams/{diagram}', [DiagramController::class, 'destroy']);
    Route::get('topics/{topic}/code-solutions', [CodeSolutionController::class, 'index']);
    Route::post('topics/{topic}/code-solutions', [CodeSolutionController::class, 'store']);
    Route::patch('code-solutions/{solution}', [CodeSolutionController::class, 'update']);
    Route::delete('code-solutions/{solution}', [CodeSolutionController::class, 'destroy']);

    // Knowledge base (docs/api/notes.md)
    Route::apiResource('notes', NoteController::class)->except('update');
    Route::patch('notes/{note}', [NoteController::class, 'update']);
    Route::apiResource('tags', TagController::class)->except(['show', 'update']);
    Route::patch('tags/{tag}', [TagController::class, 'update']);
    Route::get('search', SearchController::class);

    // Question bank (docs/api/questions.md)
    Route::post('questions/review', QuestionReviewController::class);
    Route::apiResource('questions', QuestionController::class)->except('update');
    Route::patch('questions/{question}', [QuestionController::class, 'update']);

    // Quiz engine (docs/api/quizzes.md)
    Route::apiResource('quizzes', QuizController::class)->except('update');
    Route::patch('quizzes/{quiz}', [QuizController::class, 'update']);
    Route::get('quiz-attempts', [QuizAttemptController::class, 'index']);
    Route::post('quiz-attempts', [QuizAttemptController::class, 'store']);
    Route::get('quiz-attempts/{attempt}', [QuizAttemptController::class, 'show']);
    Route::post('quiz-attempts/{attempt}/submit', [QuizAttemptController::class, 'submit']);
    // withTrashed: a question deleted during an attempt can still be answered and graded in it.
    Route::put('quiz-attempts/{attempt}/answers/{question}', [QuizAttemptController::class, 'saveAnswer'])->withTrashed();
    Route::post('quiz-attempts/{attempt}/answers/{question}/self-grade', [QuizAttemptController::class, 'selfGrade'])->withTrashed();

    // Revision engine (docs/api/revision.md)
    Route::apiResource('flashcards', FlashcardController::class)->except('update');
    Route::patch('flashcards/{flashcard}', [FlashcardController::class, 'update']);
    Route::post('notes/{note}/flashcards', [FlashcardController::class, 'storeFromNote']);
    Route::post('questions/{question}/revision', [EnrollmentController::class, 'question']);
    Route::post('revision/enroll', [EnrollmentController::class, 'bulk']);
    Route::get('revision/queue', [RevisionController::class, 'queue']);
    Route::post('revision/reviews', [RevisionController::class, 'review']);
    Route::get('revision/summary', [RevisionController::class, 'summary']);
    Route::get('revision/forecast', [RevisionController::class, 'forecast']);
    Route::get('revision/schedules', [ScheduleController::class, 'index']);
    Route::patch('revision/schedules/{schedule}', [ScheduleController::class, 'update']);
    Route::delete('revision/schedules/{schedule}', [ScheduleController::class, 'destroy']);
    Route::get('revision/logs', [RevisionLogController::class, 'index']);

    // Weekend Sprint (docs/api/weekend.md)
    Route::get('weekly-plans/current', [WeeklyPlanController::class, 'current']);
    Route::get('weekly-plans', [WeeklyPlanController::class, 'index']);
    Route::post('weekly-plans', [WeeklyPlanController::class, 'store']);
    Route::get('weekly-plans/{plan}', [WeeklyPlanController::class, 'show']);
    Route::delete('weekly-plans/{plan}', [WeeklyPlanController::class, 'destroy']);
    Route::post('weekly-plans/{plan}/assessment', [WeeklyPlanController::class, 'assessment']);
    Route::post('weekly-plans/{plan}/complete', [WeeklyPlanController::class, 'complete']);

    // Interview prep (docs/api/interviews.md)
    Route::get('interview-profiles', [InterviewProfileController::class, 'index']);
    Route::post('interview-profiles', [InterviewProfileController::class, 'store']);
    Route::patch('interview-profiles/{profile}', [InterviewProfileController::class, 'update']);
    Route::delete('interview-profiles/{profile}', [InterviewProfileController::class, 'destroy']);
    Route::get('interview-sessions', [InterviewSessionController::class, 'index']);
    Route::get('interview-sessions/{session}', [InterviewSessionController::class, 'show']);
    Route::post('interview-sessions/{session}/end', [InterviewSessionController::class, 'end']);

    // English (docs/api/english.md)
    Route::get('english/daily-words', [VocabularyController::class, 'daily']);
    Route::get('vocabulary', [VocabularyController::class, 'index']);
    Route::patch('vocabulary/{word}/status', [VocabularyController::class, 'updateStatus']);
    Route::get('practice-prompts', PracticePromptController::class);
    Route::get('practice-submissions', [PracticeSubmissionController::class, 'index']);
    Route::post('practice-submissions', [PracticeSubmissionController::class, 'store']);
    Route::get('practice-submissions/{submission}', [PracticeSubmissionController::class, 'show']);

    // AI (docs/api/ai.md). Endpoints that call the model: rate-limited, 503 without a key, 429 over the daily budget.
    Route::get('ai/usage', UsageController::class);
    Route::get('ai/conversations', [ConversationController::class, 'index']);
    Route::post('ai/conversations', [ConversationController::class, 'store']);
    Route::get('ai/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::patch('ai/conversations/{conversation}', [ConversationController::class, 'update']);
    Route::delete('ai/conversations/{conversation}', [ConversationController::class, 'destroy']);
    Route::get('ai/generations', [GenerationController::class, 'index']);
    Route::get('ai/generations/{generation}', [GenerationController::class, 'show']);

    Route::middleware(['throttle:ai', 'ai.available'])->group(function () {
        Route::post('ai/explain', ExplainController::class);
        Route::post('ai/conversations/{conversation}/messages', [MessageController::class, 'store']);
        Route::post('ai/generations', [GenerationController::class, 'store']);
        Route::post('quiz-attempts/{attempt}/ai-grade', AiGradeController::class);
        Route::post('weekly-plans/{plan}/coach', [WeeklyPlanController::class, 'coach']);
        Route::post('topics/{topic}/diagrams/draft', [DiagramController::class, 'draft']);
        Route::post('code-solutions/{solution}/review', [CodeSolutionController::class, 'review']);
        Route::post('interview-sessions', [InterviewSessionController::class, 'store']);
        Route::post('interview-sessions/{session}/answer', [InterviewSessionController::class, 'answer']);
        Route::post('interview-sessions/{session}/report', [InterviewSessionController::class, 'report']);
        Route::post('practice-submissions/{submission}/feedback', [PracticeSubmissionController::class, 'feedback']);
    });
});
