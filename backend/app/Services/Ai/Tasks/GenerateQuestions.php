<?php

namespace App\Services\Ai\Tasks;

use App\Enums\ContentSource;
use App\Enums\QuestionCategory;
use App\Enums\QuestionStatus;
use App\Enums\QuestionType;
use App\Http\Requests\V1\Questions\QuestionRules;
use App\Models\AiGeneration;
use App\Services\Ai\ContextBuilder;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Questions\QuestionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Questions for a topic, validated with the bank's own rules (QuestionRules) and inserted as
 * pending_review / source ai, owned by the user. They reach quizzes and revision only once approved.
 */
class GenerateQuestions extends GenerationTask
{
    public const PROMPT = 'generate_questions/v2';

    public function __construct(
        LlmClient $llm,
        PromptLibrary $prompts,
        private ContextBuilder $context,
        private QuestionService $questions,
    ) {
        parent::__construct($llm, $prompts);
    }

    public function run(AiGeneration $generation): array
    {
        $topic = $this->topic($generation);
        $count = (int) $generation->params['count'];
        $difficulty = (int) $generation->params['difficulty'];
        /** @var list<string> $types */
        $types = $generation->params['types'];
        $focus = $generation->params['focus'] ?? null;

        $prompt = "Write the questions for this topic.\n\n".$this->context->topic($topic, $generation->user);
        if (filled($focus)) {
            $prompt .= "\n\nFocus on:\n".PromptLibrary::data('focus', (string) $focus);
        }

        $data = $this->ask(
            $generation,
            $this->prompts->render(self::PROMPT, ['count' => $count, 'difficulty' => $difficulty, 'types' => implode(', ', $types)]),
            $prompt,
            fn (JsonSchema $s) => [
                'questions' => $s->array()->min($count)->max($count)->required()->items($s->object([
                    'type' => $s->string()->enum($types)->required(),
                    'category' => $s->string()->enum(array_column(QuestionCategory::cases(), 'value'))->required(),
                    'stem' => $s->string()->required(),
                    'expected_answer' => $s->string()->nullable()->required(),
                    'explanation' => $s->string()->nullable()->required(),
                    'code_language' => $s->string()->nullable()->required(),
                    'starter_code' => $s->string()->nullable()->required(),
                    'options' => $s->array()->required()->items($s->object([
                        'body' => $s->string()->required(),
                        'is_correct' => $s->boolean()->required(),
                        'explanation' => $s->string()->nullable()->required(),
                    ])->withoutAdditionalProperties()),
                ])->withoutAdditionalProperties()),
            ],
        );

        $list = $this->validate($data, ['questions' => ['required', 'array', 'list', "size:{$count}"], 'questions.*' => ['array']])['questions'];

        // Validate every item before writing anything.
        $items = [];
        foreach ($list as $i => $item) {
            $rules = QuestionRules::content();
            $rules['type'] = ['required', Rule::in($types)];
            $rules['expected_answer'] = ['nullable', 'string', 'max:100000', 'required_unless:type,'.implode(',', $this->choiceTypes())];
            // Difficulty is the requested one, not the model's; references are not asked for (no invented URLs).
            $valid = $this->validate([...$item, 'difficulty' => $difficulty, 'references' => null], $rules, "questions.{$i}");

            if ($error = QuestionRules::optionsError(QuestionType::from($valid['type']), array_values($valid['options'] ?? []))) {
                $this->fail("questions.{$i}.options", $error);
            }
            $items[] = $valid;
        }

        $ids = DB::transaction(fn () => array_map(fn (array $item) => $this->questions->create(
            $generation->user,
            [...$item, 'topic_id' => $topic->id, 'status' => QuestionStatus::PendingReview],
            ContentSource::Ai,
            $generation,
        )->id, $items));

        return ['question_ids' => $ids];
    }

    /** @return list<string> */
    private function choiceTypes(): array
    {
        return array_values(array_map(
            fn (QuestionType $t) => $t->value,
            array_filter(QuestionType::cases(), fn (QuestionType $t) => $t->hasOptions()),
        ));
    }
}
