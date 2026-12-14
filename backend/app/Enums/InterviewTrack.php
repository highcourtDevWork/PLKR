<?php

namespace App\Enums;

/** What the mock interview is about. The label is also what the AI interviewer is told. */
enum InterviewTrack: string
{
    case Php = 'php';
    case Laravel = 'laravel';
    case Mysql = 'mysql';
    case JavaScript = 'javascript';
    case React = 'react';
    case TypeScript = 'typescript';
    case Dsa = 'dsa';
    case RestApi = 'rest_api';
    case SystemDesign = 'system_design';
    case Architecture = 'architecture';
    case DevOps = 'devops';
    case Security = 'security';
    case Testing = 'testing';
    case ProblemSolving = 'problem_solving';
    case Communication = 'communication';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::Laravel => 'Laravel',
            self::Mysql => 'MySQL and databases',
            self::JavaScript => 'JavaScript',
            self::React => 'React',
            self::TypeScript => 'TypeScript',
            self::Dsa => 'Data structures and algorithms',
            self::RestApi => 'REST APIs and HTTP',
            self::SystemDesign => 'System design',
            self::Architecture => 'Software architecture and design patterns',
            self::DevOps => 'DevOps and cloud',
            self::Security => 'Web security',
            self::Testing => 'Software testing',
            self::ProblemSolving => 'Real-world problem solving',
            self::Communication => 'Communication and behavioural (HR) questions',
            self::Mixed => 'Mixed full-stack web development',
        };
    }

    /** Coding questions are on by default for these tracks. */
    public function codingByDefault(): bool
    {
        return in_array($this, [self::Dsa, self::Php, self::JavaScript, self::ProblemSolving], true);
    }
}
