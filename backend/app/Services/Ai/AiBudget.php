<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Ai\Exceptions\AiBudgetExceeded;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Per-user daily token cap. A day is the user's local calendar day (users.timezone). Usage is the sum of
 * input + output tokens of today's assistant messages and generations, soft-deleted conversations included.
 * Checked before a call; recorded by storing the tokens on the rows the call writes.
 */
class AiBudget
{
    public function limit(): int
    {
        return (int) config('learnos_ai.daily_token_budget');
    }

    public function usedToday(User $user): int
    {
        $since = $this->startOfDay($user);

        $generations = (int) DB::table('ai_generations')
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $since)
            ->sum(DB::raw('input_tokens + output_tokens'));

        // Conversations with a message today were touched today: the (user_id, updated_at) index narrows them.
        $messages = (int) DB::table('ai_messages')
            ->join('ai_conversations', 'ai_conversations.id', '=', 'ai_messages.ai_conversation_id')
            ->where('ai_conversations.user_id', $user->id)
            ->where('ai_conversations.updated_at', '>=', $since)
            ->where('ai_messages.created_at', '>=', $since)
            ->sum(DB::raw('COALESCE(ai_messages.input_tokens, 0) + COALESCE(ai_messages.output_tokens, 0)'));

        return $generations + $messages;
    }

    public function remaining(User $user): int
    {
        return max(0, $this->limit() - $this->usedToday($user));
    }

    /** @throws AiBudgetExceeded */
    public function ensureAvailable(User $user): void
    {
        if ($this->remaining($user) <= 0) {
            throw new AiBudgetExceeded(max(1, (int) now()->diffInSeconds($this->resetsAt($user))));
        }
    }

    /** Next local midnight, in UTC. */
    public function resetsAt(User $user): Carbon
    {
        return now($user->timezone)->addDay()->startOfDay()->utc();
    }

    private function startOfDay(User $user): Carbon
    {
        return now($user->timezone)->startOfDay()->utc();
    }
}
