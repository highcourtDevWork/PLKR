<?php

namespace App\Enums;

/** What a conversation is for. Sets the system prompt. (kb_qa and interview come in later phases.) */
enum AiPurpose: string
{
    case Assistant = 'assistant';
    case Explain = 'explain';
    case Tutor = 'tutor';
}
