/** Mirrors app/Http/Resources/V1/Revision (docs/api/revision.md). */
import type { QuestionCategory, QuestionType, Reference } from '@/features/questions/types'

export type ScheduleState = 'new' | 'learning' | 'review' | 'relearning'
/** 1 Again, 2 Hard, 3 Good, 4 Easy. */
export type Rating = 1 | 2 | 3 | 4
export type Risk = 'low' | 'medium' | 'high'
export type ItemType = 'flashcard' | 'question'
export type FlashcardSource = 'manual' | 'ai' | 'seed'

export interface TopicRef {
  id: number
  title: string
}

export interface Flashcard {
  id: number
  topic_id: number | null
  /** null when the card is unfiled. */
  topic: TopicRef | null
  note_id: number | null
  front: string
  back: string
  hint: string | null
  source: FlashcardSource
  is_system: boolean
  can_edit: boolean
  /** The current user's schedule, or null when the card isn't in their revision. */
  schedule: { id: number; state: ScheduleState; due_at: string; is_suspended: boolean } | null
  created_at: string
  updated_at: string
}

export interface FlashcardFilters {
  topic_id?: number
  note_id?: number
  q?: string
  page?: number
}

export interface Schedule {
  id: number
  item_type: ItemType
  flashcard_id: number | null
  question_id: number | null
  topic_id: number | null
  state: ScheduleState
  step: number
  /** null for new items. */
  stability: number | null
  difficulty: number | null
  due_at: string
  last_reviewed_at: string | null
  reps: number
  lapses: number
  is_suspended: boolean
  retrievability: number | null
  forgetting_risk: number | null
  risk: Risk | null
  /** Present on GET /revision/schedules and inside queue items only. */
  item?: { id: number; text: string; question_type: QuestionType | null }
  topic?: TopicRef | null
  created_at: string
}

export interface ScheduleFilters {
  state?: ScheduleState
  risk?: Risk
  type?: ItemType
  topic_id?: number
  is_suspended?: 'true' | 'false'
  sort?: 'due_at' | '-last_reviewed_at'
  page?: number
}

export interface Projection {
  rating: Rating
  state: ScheduleState
  interval_seconds: number
  due_at: string
}

export interface QueueQuestion {
  id: number
  type: QuestionType
  category: QuestionCategory
  difficulty: number
  stem: string
  code_language: string | null
  starter_code: string | null
  /** Choice questions: id and body only (no correctness). Open questions: []. */
  options: { id: number; body: string }[]
  /** Open questions only; always null for choice questions. */
  expected_answer: string | null
  explanation: string | null
}

export interface QueueItem {
  schedule: Schedule
  topic: TopicRef | null
  flashcard: { id: number; front: string; back: string; hint: string | null; note_id: number | null } | null
  question: QueueQuestion | null
  /** Always 4 entries, ratings 1–4 in order. */
  projections: Projection[]
}

export interface QueueScope {
  topic_id?: number
  learning_path_id?: number
}

export interface Queue {
  data: QueueItem[]
  meta: { counts: { due: number; new: number; total: number }; next_due_at: string | null; server_now: string }
}

export interface ReviewInput {
  schedule_id: number
  rating: Rating
  duration_ms: number
  /** Option ids; choice questions only. */
  answer?: number[]
}

export interface ReviewOutcome {
  schedule: Schedule
  /** The rating that was applied. */
  rating: Rating
  submitted_rating: Rating
  forced_again: boolean
  /** null for flashcards. */
  result: {
    /** null when nothing was auto-checked (open question, or no answer sent). */
    is_correct: boolean | null
    correct_option_ids: number[]
    options: { id: number; body: string; is_correct: boolean; explanation: string | null }[]
    expected_answer: string | null
    explanation: string | null
    references: Reference[]
  } | null
}

export interface RevisionSummary {
  due_now: number
  new_available: number
}

export interface ForecastDay {
  date: string
  due: number
}

export interface EnrollResult {
  enrolled: number
  already_enrolled: number
}

export const RATINGS: { value: Rating; label: string }[] = [
  { value: 1, label: 'Again' },
  { value: 2, label: 'Hard' },
  { value: 3, label: 'Good' },
  { value: 4, label: 'Easy' },
]

export const STATES: { value: ScheduleState; label: string }[] = [
  { value: 'new', label: 'New' },
  { value: 'learning', label: 'Learning' },
  { value: 'review', label: 'Review' },
  { value: 'relearning', label: 'Relearning' },
]

export const RISKS: { value: Risk; label: string }[] = [
  { value: 'low', label: 'Low risk' },
  { value: 'medium', label: 'Medium risk' },
  { value: 'high', label: 'High risk' },
]

export const stateLabel = (s: ScheduleState) => STATES.find((x) => x.value === s)?.label ?? s
