<?php

namespace App\Enums;

/** The answer format. What a question is about is its QuestionCategory. */
enum QuestionType: string
{
    case SingleChoice = 'single_choice';
    case MultiChoice = 'multi_choice';
    case TrueFalse = 'true_false';
    case ShortAnswer = 'short_answer';
    case LongAnswer = 'long_answer';
    case Coding = 'coding';

    /** Choice questions have options and are graded automatically. */
    public function hasOptions(): bool
    {
        return in_array($this, [self::SingleChoice, self::MultiChoice, self::TrueFalse], true);
    }

    /** Exactly one option is correct. */
    public function hasSingleAnswer(): bool
    {
        return $this === self::SingleChoice || $this === self::TrueFalse;
    }
}
