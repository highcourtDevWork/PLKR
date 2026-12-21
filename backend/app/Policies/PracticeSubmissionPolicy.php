<?php

namespace App\Policies;

use App\Models\PracticeSubmission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Submissions are private: another user's submission is reported as missing (404). */
class PracticeSubmissionPolicy
{
    public function view(User $user, PracticeSubmission $submission): Response
    {
        return $submission->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, PracticeSubmission $submission): Response
    {
        return $this->view($user, $submission);
    }
}
