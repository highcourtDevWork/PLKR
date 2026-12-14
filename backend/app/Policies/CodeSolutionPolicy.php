<?php

namespace App\Policies;

use App\Models\CodeSolution;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Code solutions are private to their owner, even on system topics. */
class CodeSolutionPolicy
{
    public function update(User $user, CodeSolution $solution): Response
    {
        return $solution->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, CodeSolution $solution): Response
    {
        return $this->update($user, $solution);
    }
}
