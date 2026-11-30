<?php

namespace App\Services\Ai;

use App\Enums\AiMessageRole;
use App\Enums\AiPurpose;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Note;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Assistant conversations. A turn sends the system prompt for the conversation's purpose, the context
 * (topic or note, as delimited data) and the last N messages; both messages are stored only when the
 * model answered, the assistant one with the tokens.
 */
class ConversationService
{
    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
        private ContextBuilder $context,
    ) {}

    public static function promptFor(AiPurpose $purpose): string
    {
        return 'chat_'.$purpose->value.'/v1';
    }

    /**
     * @param  array{purpose: string, title?: string|null, context_type?: string|null, context_id?: int|null}  $data  validated
     */
    public function create(User $user, array $data): AiConversation
    {
        $conversation = $user->aiConversations()->make($data);
        $conversation->provider = $this->llm->provider();
        $conversation->model = $this->llm->model();
        $conversation->save();

        return $conversation;
    }

    /**
     * @return array{user: AiMessage, assistant: AiMessage}
     */
    public function reply(AiConversation $conversation, User $user, string $content): array
    {
        $history = $conversation->messages()
            ->latest('id')
            ->limit((int) config('learnos_ai.history_messages'))
            ->get(['id', 'role', 'content'])
            ->reverse()
            ->map(fn (AiMessage $m) => new LlmMessage($m->role->value, $m->content))
            ->values()
            ->all();

        $turn = $content;
        if ($context = $this->contextFor($conversation, $user)) {
            // Context rides on the newest user turn, so it is always present however long the history.
            $turn = "Context for this conversation:\n\n{$context}\n\nMy message:\n".PromptLibrary::data('message', $content);
        }

        $prompt = self::promptFor($conversation->purpose);
        $response = $this->llm->chat(
            $this->prompts->render($prompt),
            [...$history, LlmMessage::user($turn)],
            LlmOptions::sync(),
        );

        return DB::transaction(function () use ($conversation, $content, $response, $prompt) {
            $userMessage = $this->message($conversation, AiMessageRole::User, $content);
            $assistant = $this->message($conversation, AiMessageRole::Assistant, $response->text, $response, $prompt);

            if ($conversation->title === null) {
                $conversation->title = Str::limit(Str::squish($content), 80);
            }
            $conversation->model = $response->model;
            $conversation->touch(); // keeps the list order and the budget's "touched today" filter right

            return ['user' => $userMessage, 'assistant' => $assistant];
        });
    }

    private function message(AiConversation $conversation, AiMessageRole $role, string $content, ?LlmResponse $response = null, ?string $prompt = null): AiMessage
    {
        $message = new AiMessage;
        $message->ai_conversation_id = $conversation->id;
        $message->role = $role;
        $message->content = $content;
        if ($response) {
            $message->input_tokens = $response->inputTokens;
            $message->output_tokens = $response->outputTokens;
            $message->meta = ['model' => $response->model, 'finish_reason' => $response->finishReason, 'prompt' => $prompt];
        }
        $message->save();

        return $message;
    }

    /** The context as prompt data; a deleted context, or a note the user doesn't share with the AI, adds nothing. */
    private function contextFor(AiConversation $conversation, User $user): ?string
    {
        $context = $conversation->loadMissing('context')->context;

        return match (true) {
            $context instanceof Topic => $this->context->topic($context, $user, withNotes: true),
            $context instanceof Note => $this->context->note($context, $user),
            default => null,
        };
    }
}
