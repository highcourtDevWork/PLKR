<?php

namespace App\Services\Ai;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Jobs\RunAiGeneration;
use App\Models\AiGeneration;
use App\Models\QuizAttempt;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Tasks\GenerateFlashcards;
use App\Services\Ai\Tasks\GenerateNote;
use App\Services\Ai\Tasks\GenerateQuestions;
use App\Services\Ai\Tasks\GradeOpenAnswers;

/** Records queued AI work and dispatches it. The SPA polls GET /ai/generations/{id}. */
class GenerationService
{
    public function __construct(private LlmClient $llm) {}

    /**
     * @param  array<string, mixed>  $params  validated, per kind
     */
    public function request(User $user, AiGenerationKind $kind, Topic $topic, array $params): AiGeneration
    {
        $prompt = match ($kind) {
            AiGenerationKind::Questions => GenerateQuestions::PROMPT,
            AiGenerationKind::Flashcards => GenerateFlashcards::PROMPT,
            default => GenerateNote::promptFor($kind),
        };

        return $this->queue($user, $kind, [...$params, 'prompt' => $prompt], $topic);
    }

    /** Grading of the attempt's written answers that wait for a grade. */
    public function requestEvaluation(User $user, QuizAttempt $attempt): AiGeneration
    {
        return $this->queue($user, AiGenerationKind::Evaluation, ['prompt' => GradeOpenAnswers::PROMPT], subject: $attempt);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function queue(User $user, AiGenerationKind $kind, array $params, ?Topic $topic = null, ?QuizAttempt $subject = null): AiGeneration
    {
        $generation = new AiGeneration;
        $generation->user_id = $user->id;
        $generation->kind = $kind;
        $generation->topic_id = $topic?->id;
        $generation->subject_type = $subject ? 'quiz_attempt' : null;
        $generation->subject_id = $subject?->id;
        $generation->params = $params;
        $generation->status = AiGenerationStatus::Queued;
        $generation->provider = $this->llm->provider();
        $generation->model = $this->llm->model();
        $generation->save();

        RunAiGeneration::dispatch($generation->id);

        return $generation;
    }
}
