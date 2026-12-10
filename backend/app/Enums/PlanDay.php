<?php

namespace App\Enums;

/** Which part of the weekend a planned topic belongs to: learning new material, or practice and revision. */
enum PlanDay: string
{
    case Learn = 'learn';
    case Practice = 'practice';
}
