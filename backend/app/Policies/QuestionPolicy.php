<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Own questions: full access. System bank: read-only (403 on write). Other users' questions: 404. */
class QuestionPolicy
{
    public function view(User $user, Question $question): Response
    {
        return $question->isSystem() || $question->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Question $question): Response
    {
        if ($question->isOwnedBy($user)) {
            return Response::allow();
        }

        return $question->isSystem()
            ? Response::deny('Built-in questions are read-only.')
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Question $question): Response
    {
        return $this->update($user, $question);
    }
}
