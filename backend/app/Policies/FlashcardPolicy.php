<?php

namespace App\Policies;

use App\Models\Flashcard;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Own cards: full access. System cards: read-only (403 on write). Other users' cards: 404. */
class FlashcardPolicy
{
    public function view(User $user, Flashcard $card): Response
    {
        return $card->isSystem() || $card->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Flashcard $card): Response
    {
        if ($card->isOwnedBy($user)) {
            return Response::allow();
        }

        return $card->isSystem()
            ? Response::deny('Built-in flashcards are read-only.')
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Flashcard $card): Response
    {
        return $this->update($user, $card);
    }
}
