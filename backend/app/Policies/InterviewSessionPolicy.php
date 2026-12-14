<?php

namespace App\Policies;

use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Interview sessions are private: another user's session is reported as missing (404). */
class InterviewSessionPolicy
{
    public function view(User $user, InterviewSession $session): Response
    {
        return $session->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, InterviewSession $session): Response
    {
        return $this->view($user, $session);
    }
}
