<?php

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Conversations are private: another user's conversation is reported as missing (404). */
class AiConversationPolicy
{
    public function view(User $user, AiConversation $conversation): Response
    {
        return $conversation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, AiConversation $conversation): Response
    {
        return $this->view($user, $conversation);
    }

    public function delete(User $user, AiConversation $conversation): Response
    {
        return $this->view($user, $conversation);
    }
}
