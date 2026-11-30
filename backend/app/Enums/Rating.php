<?php

namespace App\Enums;

/** The answer to "how well did you recall it?" (FSRS grade G). Sent and returned as a number. */
enum Rating: int
{
    case Again = 1;
    case Hard = 2;
    case Good = 3;
    case Easy = 4;
}
