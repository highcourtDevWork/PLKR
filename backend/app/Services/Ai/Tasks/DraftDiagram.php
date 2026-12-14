<?php

namespace App\Services\Ai\Tasks;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;

/**
 * A Mermaid diagram draft for a topic. Synchronous; recorded as a succeeded `diagram` generation.
 * Nothing is saved as a diagram: the user edits the draft and saves it.
 */
class DraftDiagram
{
    public const PROMPT = 'diagram/v1';

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
        private ContextBuilder $context,
    ) {}

    /**
     * @return array{source: string, generation: AiGeneration}
     */
    public function run(User $user, Topic $topic, ?string $focus): array
    {
        $parts = [$this->context->topic($topic, $user)];
        if (filled($focus)) {
            $parts[] = PromptLibrary::data('focus', (string) $focus);
        }

        $response = $this->llm->chat(
            $this->prompts->render(self::PROMPT),
            [LlmMessage::user("Draw a diagram of this topic.\n\n".implode("\n\n", $parts))],
            LlmOptions::sync(),
        );
        $source = self::stripFences($response->text);

        $generation = new AiGeneration;
        $generation->user_id = $user->id;
        $generation->kind = AiGenerationKind::Diagram;
        $generation->topic_id = $topic->id;
        $generation->params = ['focus' => $focus, 'prompt' => self::PROMPT];
        $generation->status = AiGenerationStatus::Succeeded;
        $generation->output = ['source' => $source];
        $generation->provider = $response->provider;
        $generation->model = $response->model;
        $generation->input_tokens = $response->inputTokens;
        $generation->output_tokens = $response->outputTokens;
        $generation->completed_at = now();
        $generation->save();

        return ['source' => $source, 'generation' => $generation];
    }

    /** Models often wrap the diagram in a ```mermaid fence despite the prompt. */
    public static function stripFences(string $text): string
    {
        $text = trim($text);
        if (preg_match('/^```[a-z]*\s*\n(.*?)\n?```$/is', $text, $m)) {
            return trim($m[1]);
        }

        return $text;
    }
}
