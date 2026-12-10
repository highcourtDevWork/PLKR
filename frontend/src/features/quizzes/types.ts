/** Mirrors app/Http/Resources/V1/Quizzes (docs/api/quizzes.md). */
import type { QuestionCategory, QuestionType, Reference } from '@/features/questions/types'

export type QuizMode = 'practice' | 'assessment'
export type QuizScopeType = 'topic' | 'module' | 'learning_path' | 'weekly_plan'
export type AttemptStatus = 'in_progress' | 'submitted' | 'graded'

export interface QuizScope {
  type: QuizScopeType
  id: number
  /** null when the topic, module or path was deleted. */
  title?: string | null
}

export interface Quiz {
  id: number
  title: string
  scope: QuizScope
  mode: QuizMode
  question_count: number
  time_limit_seconds: number | null
  difficulty_min: number | null
  difficulty_max: number | null
  types: QuestionType[] | null
  attempts_count?: number
  created_at: string
  updated_at: string
}

export interface QuizAttempt {
  id: number
  quiz_id: number | null
  title: string
  scope: QuizScope
  mode: QuizMode
  status: AttemptStatus
  timed_out: boolean
  started_at: string
  expires_at: string | null
  submitted_at: string | null
  question_count: number
  correct_count: number | null
  score: number | null
  max_score: number | null
  percentage: number | null
}

export interface AttemptQuestion {
  position: number
  question: {
    id: number
    type: QuestionType
    category: QuestionCategory
    difficulty: number
    stem: string
    code_language: string | null
    starter_code: string | null
    /** `explanation` only after submission. */
    options: { id: number; body: string; explanation?: string | null }[]
  }
  answer: { selected_option_ids: number[]; answer_text: string | null; answered_at: string | null }
  /** null while the attempt is in progress: nothing about correctness is sent before submission. */
  result: {
    is_correct: boolean | null
    score: number | null
    graded_by: 'auto' | 'self' | 'ai' | null
    /** Markdown from AI grading; kept when the user self-grades afterwards. */
    ai_feedback: string | null
    correct_option_ids: number[]
    expected_answer: string | null
    explanation: string | null
    references: Reference[]
  } | null
}

export interface QuizAttemptDetail extends QuizAttempt {
  server_now: string
  answered_count: number
  questions: AttemptQuestion[]
}

export const SCOPE_LABELS: Record<QuizScopeType, string> = { topic: 'Topic', module: 'Module', learning_path: 'Learning path', weekly_plan: 'Weekly plan' }
