<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Saved quizzes are private: another user's quiz is reported as missing (404). */
class QuizPolicy
{
    public function view(User $user, Quiz $quiz): Response
    {
        return $quiz->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Quiz $quiz): Response
    {
        return $this->view($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): Response
    {
        return $this->view($user, $quiz);
    }
}
