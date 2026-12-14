<?php

namespace App\Policies;

use App\Models\InterviewProfile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Interview profiles are private: another user's profile is reported as missing (404). */
class InterviewProfilePolicy
{
    public function view(User $user, InterviewProfile $profile): Response
    {
        return $profile->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, InterviewProfile $profile): Response
    {
        return $this->view($user, $profile);
    }

    public function delete(User $user, InterviewProfile $profile): Response
    {
        return $this->view($user, $profile);
    }
}
