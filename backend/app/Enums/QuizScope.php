<?php

namespace App\Enums;

enum QuizScope: string
{
    case Topic = 'topic';
    case Module = 'module';
    case LearningPath = 'learning_path';
    case WeeklyPlan = 'weekly_plan'; // the topics of a weekend plan (the weekly assessment)
}
