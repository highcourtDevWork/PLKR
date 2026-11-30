<?php

namespace App\Policies;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Attempts are private: another user's attempt is reported as missing (404). */
class QuizAttemptPolicy
{
    public function view(User $user, QuizAttempt $attempt): Response
    {
        return $attempt->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, QuizAttempt $attempt): Response
    {
        return $this->view($user, $attempt);
    }
}
