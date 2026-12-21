<?php

namespace App\Enums;

enum PracticeKind: string
{
    case Sentence = 'sentence';
    case Paragraph = 'paragraph';
    case Email = 'email';
    case Speaking = 'speaking';
    case Interview = 'interview';

    /** What the learner was doing, for the AI prompt. */
    public function description(): string
    {
        return match ($this) {
            self::Sentence => 'writing single sentences to practise grammar',
            self::Paragraph => 'writing a short text',
            self::Email => 'writing a professional email or chat message',
            self::Speaking => 'speaking about a topic',
            self::Interview => 'answering a job interview question in English',
        };
    }
}
