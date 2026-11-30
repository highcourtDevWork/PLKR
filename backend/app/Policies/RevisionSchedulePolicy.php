<?php

namespace App\Policies;

use App\Models\RevisionSchedule;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Schedules are private progress data: another user's schedule is reported as missing (404). */
class RevisionSchedulePolicy
{
    public function view(User $user, RevisionSchedule $schedule): Response
    {
        return $schedule->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, RevisionSchedule $schedule): Response
    {
        return $this->view($user, $schedule);
    }

    public function delete(User $user, RevisionSchedule $schedule): Response
    {
        return $this->view($user, $schedule);
    }
}
