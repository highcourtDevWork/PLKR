<?php

namespace App\Enums;

enum QuizScope: string
{
    case Topic = 'topic';
    case Module = 'module';
    case LearningPath = 'learning_path';
}
