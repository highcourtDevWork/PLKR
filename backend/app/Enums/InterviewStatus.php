<?php

namespace App\Enums;

enum InterviewStatus: string
{
    case InProgress = 'in_progress';
    case Evaluating = 'evaluating'; // ended; the report is being (or failed to be) written
    case Completed = 'completed';
}
