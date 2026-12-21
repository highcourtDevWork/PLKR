<?php

namespace App\Jobs;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Services\Ai\AiBudget;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Tasks\GenerateFlashcards;
use App\Services\Ai\Tasks\GenerateNote;
use App\Services\Ai\Tasks\GenerateQuestions;
use App\Services\Ai\Tasks\GenerationTask;
use App\Services\Ai\Tasks\GradeOpenAnswers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;
use Throwable;

/**
 * Runs one queued generation: queued → running → succeeded | failed. Not retried: a failed generation
 * keeps its error and the user asks again. AI errors (provider failure, invalid output, budget) fail it
 * cleanly; anything unexpected fails it through failed().
 */
class RunAiGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $generationId) {}

    public function handle(AiBudget $budget): void
    {
        $generation = AiGeneration::with(['user', 'topic'])->find($this->generationId);
        if (! $generation || $generation->status !== AiGenerationStatus::Queued) {
            return;
        }

        $generation->status = AiGenerationStatus::Running;
        $generation->save();

        try {
            // The budget was checked when the generation was requested; others may have used it up since.
            $budget->ensureAvailable($generation->user);
            $generation->output = $this->task($generation->kind)->run($generation);
            $generation->status = AiGenerationStatus::Succeeded;
        } catch (AiException $e) {
            $generation->status = AiGenerationStatus::Failed;
            $generation->error = $e->getMessage();
        }

        $generation->completed_at = now();
        $generation->save();
    }

    public function failed(?Throwable $exception): void
    {
        AiGeneration::whereKey($this->generationId)
            ->whereIn('status', [AiGenerationStatus::Queued, AiGenerationStatus::Running])
            ->update(['status' => AiGenerationStatus::Failed, 'error' => 'The generation failed unexpectedly.', 'completed_at' => now()]);
    }

    private function task(AiGenerationKind $kind): GenerationTask
    {
        return app(match ($kind) {
            AiGenerationKind::Questions => GenerateQuestions::class,
            AiGenerationKind::Flashcards => GenerateFlashcards::class,
            AiGenerationKind::Notes, AiGenerationKind::Examples => GenerateNote::class,
            AiGenerationKind::Evaluation => GradeOpenAnswers::class,
            AiGenerationKind::Explain, AiGenerationKind::Coach, AiGenerationKind::Diagram, AiGenerationKind::CodeReview,
            AiGenerationKind::Interview, AiGenerationKind::InterviewReport, AiGenerationKind::EnglishFeedback => throw new LogicException('Synchronous AI tasks are not queued.'),
        });
    }
}
