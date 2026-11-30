<?php

namespace App\Enums;

enum ExplainLevel: string
{
    case Eli5 = 'eli5';
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    /** How the prompt describes the audience. */
    public function audience(): string
    {
        return match ($this) {
            self::Eli5 => 'a curious 10-year-old: no jargon, everyday analogies, very short sentences',
            self::Beginner => 'a beginner: define every term, one idea at a time, one simple example',
            self::Intermediate => 'a practitioner: assume the basics, focus on how it works and when to use it, with a realistic example',
            self::Advanced => 'an expert: internals, trade-offs, edge cases and performance, concise',
        };
    }
}
