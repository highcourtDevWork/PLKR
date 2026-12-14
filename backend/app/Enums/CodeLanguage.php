<?php

namespace App\Enums;

/** Languages of the code editor. Which ones run in the browser is decided by the frontend. */
enum CodeLanguage: string
{
    case Php = 'php';
    case JavaScript = 'javascript';
    case TypeScript = 'typescript';
    case Python = 'python';
    case Html = 'html';
    case Sql = 'sql';
    case Java = 'java';
    case Cpp = 'cpp';

    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::JavaScript => 'JavaScript',
            self::TypeScript => 'TypeScript',
            self::Python => 'Python',
            self::Html => 'HTML/CSS/JS',
            self::Sql => 'SQL',
            self::Java => 'Java',
            self::Cpp => 'C++',
        };
    }
}
