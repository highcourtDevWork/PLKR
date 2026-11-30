<?php

namespace App\Policies;

use App\Models\AiGeneration;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Generations are private: another user's generation is reported as missing (404). */
class AiGenerationPolicy
{
    public function view(User $user, AiGeneration $generation): Response
    {
        return $generation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
