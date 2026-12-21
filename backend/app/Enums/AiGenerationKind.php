<?php

namespace App\Enums;

/**
 * questions, notes, flashcards and examples are requested through POST /ai/generations (queued).
 * explain is recorded by the synchronous POST /ai/explain; evaluation by POST /quiz-attempts/{attempt}/ai-grade.
 */
enum AiGenerationKind: string
{
    case Questions = 'questions';
    case Notes = 'notes';
    case Flashcards = 'flashcards';
    case Examples = 'examples';
    case Explain = 'explain';
    case Evaluation = 'evaluation';
    case Coach = 'coach'; // POST /weekly-plans/{plan}/coach
    case Diagram = 'diagram'; // POST /topics/{topic}/diagrams/draft
    case CodeReview = 'code_review'; // POST /code-solutions/{solution}/review
    case Interview = 'interview'; // one interviewer turn (start or answer)
    case InterviewReport = 'interview_report'; // POST /interview-sessions/{session}/report
    case EnglishFeedback = 'english_feedback'; // POST /practice-submissions/{submission}/feedback

    /** @return list<self> */
    public static function requestable(): array
    {
        return [self::Questions, self::Notes, self::Flashcards, self::Examples];
    }
}
