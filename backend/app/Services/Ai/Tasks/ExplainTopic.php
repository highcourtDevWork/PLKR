<?php

namespace App\Services\Ai\Tasks;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Enums\ContentSource;
use App\Enums\ExplainLevel;
use App\Enums\NoteKind;
use App\Models\AiGeneration;
use App\Models\Note;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Notes\NoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Synchronous explanation of a topic and/or a piece of text at a level. Recorded as a succeeded
 * `explain` generation (tokens, prompt version, result); optionally saved as an AI note under the topic.
 */
class ExplainTopic
{
    public const PROMPT = 'explain/v1';

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
        private ContextBuilder $context,
        private NoteService $notes,
    ) {}

    /**
     * @return array{explanation: string, note: Note|null, generation: AiGeneration}
     */
    public function run(User $user, ?Topic $topic, ?string $text, ExplainLevel $level, bool $saveAsNote): array
    {
        $parts = [];
        if ($topic) {
            $parts[] = $this->context->topic($topic, $user);
        }
        if (filled($text)) {
            $parts[] = PromptLibrary::data('question', (string) $text);
        }

        $response = $this->llm->chat(
            $this->prompts->render(self::PROMPT, ['audience' => $level->audience()]),
            [LlmMessage::user("Explain the following.\n\n".implode("\n\n", $parts))],
            LlmOptions::sync(),
        );

        return DB::transaction(function () use ($user, $topic, $text, $level, $saveAsNote, $response) {
            $note = null;
            if ($saveAsNote) {
                $title = $topic
                    ? Str::limit("{$topic->title}: explained ({$level->value})", 200, '')
                    : Str::limit(Str::squish((string) $text), 150);
                $note = $this->notes->create($user, [
                    'title' => $title,
                    'body' => $response->text,
                    'kind' => NoteKind::Explanation,
                    'topic_id' => $topic?->id,
                ], ContentSource::Ai);
            }

            $generation = new AiGeneration;
            $generation->user_id = $user->id;
            $generation->kind = AiGenerationKind::Explain;
            $generation->topic_id = $topic?->id;
            $generation->params = ['level' => $level->value, 'text' => $text, 'save_as_note' => $saveAsNote, 'prompt' => self::PROMPT];
            $generation->status = AiGenerationStatus::Succeeded;
            $generation->output = ['explanation' => $response->text, 'note_id' => $note?->id];
            $generation->provider = $response->provider;
            $generation->model = $response->model;
            $generation->input_tokens = $response->inputTokens;
            $generation->output_tokens = $response->outputTokens;
            $generation->completed_at = now();
            $generation->save();

            return ['explanation' => $response->text, 'note' => $note, 'generation' => $generation];
        });
    }
}
