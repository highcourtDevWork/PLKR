<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Auth\Access\Response;

/** Plans are private: another user's plan is reported as missing (404). */
class WeeklyPlanPolicy
{
    public function view(User $user, WeeklyPlan $plan): Response
    {
        return $plan->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, WeeklyPlan $plan): Response
    {
        return $this->view($user, $plan);
    }

    public function delete(User $user, WeeklyPlan $plan): Response
    {
        return $this->view($user, $plan);
    }
}
