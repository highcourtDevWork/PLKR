<?php

namespace App\Enums;

/** in_progress -> submitted (open answers wait for self-grading) -> graded. */
enum AttemptStatus: string
{
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Graded = 'graded';
}
