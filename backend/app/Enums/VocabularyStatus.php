<?php

namespace App\Enums;

/** new: introduced as a daily word; learning: has a flashcard in revision; known: no longer reviewed. */
enum VocabularyStatus: string
{
    case New = 'new';
    case Learning = 'learning';
    case Known = 'known';
}
