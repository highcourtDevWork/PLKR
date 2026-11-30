<?php

namespace App\Enums;

/** What a question tests, independent of its answer format. */
enum QuestionCategory: string
{
    case Concept = 'concept';
    case Practical = 'practical';
    case Scenario = 'scenario';
    case Debugging = 'debugging';
    case Architecture = 'architecture';
    case Interview = 'interview';
    case ProblemSolving = 'problem_solving';
    case Communication = 'communication';
}
