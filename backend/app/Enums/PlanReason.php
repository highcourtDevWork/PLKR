<?php

namespace App\Enums;

/** Why a topic is in a weekly plan. */
enum PlanReason: string
{
    case New = 'new'; // next unstarted topic of a focus path
    case Continue = 'continue'; // already in progress
    case CarryOver = 'carry_over'; // planned last week and not completed
    case Weak = 'weak'; // low accuracy or forgotten in recent practice
}
