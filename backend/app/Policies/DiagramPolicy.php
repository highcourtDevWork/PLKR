<?php

namespace App\Policies;

use App\Models\Diagram;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Diagrams are private to their owner, even on system topics. */
class DiagramPolicy
{
    public function update(User $user, Diagram $diagram): Response
    {
        return $diagram->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Diagram $diagram): Response
    {
        return $this->update($user, $diagram);
    }
}
