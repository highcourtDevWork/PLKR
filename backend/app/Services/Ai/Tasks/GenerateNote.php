<?php

namespace App\Services\Ai\Tasks;

use App\Enums\AiGenerationKind;
use App\Enums\ContentSource;
use App\Enums\NoteKind;
use App\Models\AiGeneration;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Notes\NoteService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/** One note filed under the topic: study notes (kind general) or worked examples (kind example). Source ai. */
class GenerateNote extends GenerationTask
{
    public function __construct(
        LlmClient $llm,
        PromptLibrary $prompts,
        private ContextBuilder $context,
        private NoteService $notes,
    ) {
        parent::__construct($llm, $prompts);
    }

    public static function promptFor(AiGenerationKind $kind): string
    {
        return $kind === AiGenerationKind::Examples ? 'generate_examples/v1' : 'generate_notes/v1';
    }

    public function run(AiGeneration $generation): array
    {
        $topic = $this->topic($generation);
        $focus = $generation->params['focus'] ?? null;

        $prompt = "Write the note for this topic.\n\n".$this->context->topic($topic, $generation->user);
        if (filled($focus)) {
            $prompt .= "\n\nFocus on:\n".PromptLibrary::data('focus', (string) $focus);
        }

        $data = $this->ask(
            $generation,
            $this->prompts->render(self::promptFor($generation->kind)),
            $prompt,
            fn (JsonSchema $s) => [
                'title' => $s->string()->required(),
                'body' => $s->string()->required(),
            ],
        );

        $valid = $this->validate($data, [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:200000'],
        ]);

        $note = $this->notes->create($generation->user, [
            'title' => $valid['title'],
            'body' => $valid['body'],
            'kind' => $generation->kind === AiGenerationKind::Examples ? NoteKind::Example : NoteKind::General,
            'topic_id' => $topic->id,
        ], ContentSource::Ai);

        return ['note_id' => $note->id];
    }
}
