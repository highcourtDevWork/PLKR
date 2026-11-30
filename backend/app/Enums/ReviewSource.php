<?php

namespace App\Enums;

/** Where a revision log entry came from. Quiz answers feeding the scheduler are future work. */
enum ReviewSource: string
{
    case Review = 'review';
    case Quiz = 'quiz';
}
