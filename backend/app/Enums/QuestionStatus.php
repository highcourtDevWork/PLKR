<?php

namespace App\Enums;

/**
 * Only approved questions are used in quizzes. pending_review and rejected are set by the AI review
 * flow (Phase 7); users can choose draft, approved or archived.
 */
enum QuestionStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Archived = 'archived';

    /** @return list<self> */
    public static function userSettable(): array
    {
        return [self::Draft, self::Approved, self::Archived];
    }
}
