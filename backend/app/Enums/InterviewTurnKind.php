<?php

namespace App\Enums;

enum InterviewTurnKind: string
{
    case Question = 'question';
    case FollowUp = 'follow_up';
}
