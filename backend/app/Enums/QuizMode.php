<?php

namespace App\Enums;

enum QuizMode: string
{
    /** Untimed, for learning. */
    case Practice = 'practice';

    /** May have a time limit enforced by the server. */
    case Assessment = 'assessment';
}
