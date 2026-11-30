<?php

namespace App\Services\Ai\Tasks;

use App\Enums\ContentSource;
use App\Models\AiGeneration;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Revision\FlashcardService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;

/** Flashcards for a topic. Created as source ai and enrolled into the user's revision at once. */
class GenerateFlashcards extends GenerationTask
{
    public const PROMPT = 'generate_flashcards/v1';

    public function __construct(
        LlmClient $llm,
        PromptLibrary $prompts,
        private ContextBuilder $context,
        private FlashcardService $flashcards,
    ) {
        parent::__construct($llm, $prompts);
    }

    public function run(AiGeneration $generation): array
    {
        $topic = $this->topic($generation);
        $count = (int) $generation->params['count'];

        $data = $this->ask(
            $generation,
            $this->prompts->render(self::PROMPT, ['count' => $count]),
            "Write the flashcards for this topic.\n\n".$this->context->topic($topic, $generation->user),
            fn (JsonSchema $s) => [
                'cards' => $s->array()->min($count)->max($count)->required()->items($s->object([
                    'front' => $s->string()->required(),
                    'back' => $s->string()->required(),
                    'hint' => $s->string()->nullable()->required(),
                ])->withoutAdditionalProperties()),
            ],
        );

        $cards = $this->validate($data, [
            'cards' => ['required', 'array', 'list', "size:{$count}"],
            'cards.*' => ['array'],
            'cards.*.front' => ['required', 'string', 'max:10000'],
            'cards.*.back' => ['required', 'string', 'max:10000'],
            'cards.*.hint' => ['nullable', 'string', 'max:255'],
        ])['cards'];

        $ids = DB::transaction(fn () => array_map(fn (array $card) => $this->flashcards->create(
            $generation->user,
            ['topic_id' => $topic->id, 'front' => $card['front'], 'back' => $card['back'], 'hint' => $card['hint'] ?? null],
            source: ContentSource::Ai,
        )->id, $cards));

        return ['flashcard_ids' => $ids];
    }
}
