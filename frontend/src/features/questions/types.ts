/** Mirrors app/Http/Resources/V1/Questions/QuestionResource.php (docs/api/questions.md). */
import type { ContentSource, Tag } from '@/features/notes/types'

export type QuestionType = 'single_choice' | 'multi_choice' | 'true_false' | 'short_answer' | 'long_answer' | 'coding'
export type QuestionCategory =
  | 'concept'
  | 'practical'
  | 'scenario'
  | 'debugging'
  | 'architecture'
  | 'interview'
  | 'problem_solving'
  | 'communication'
export type QuestionStatus = 'draft' | 'pending_review' | 'approved' | 'rejected' | 'archived'
export type QuestionSource = ContentSource | 'seed'

export interface QuestionOption {
  id: number
  body: string
  is_correct: boolean
  explanation: string | null
  position: number
}

export interface Reference {
  title: string
  url: string
}

export interface Question {
  id: number
  topic_id: number
  topic: { id: number; title: string } | null
  learning_path?: { id: number; title: string }
  type: QuestionType
  category: QuestionCategory
  difficulty: number
  stem: string
  expected_answer: string | null
  explanation: string | null
  references: Reference[]
  code_language: string | null
  starter_code: string | null
  status: QuestionStatus
  source: QuestionSource
  /** The AI generation that wrote it (null otherwise). */
  ai_generation_id: number | null
  is_system: boolean
  can_edit: boolean
  /** show / store / update only. */
  options?: QuestionOption[]
  /** list only. */
  options_count?: number
  tags: Tag[]
  created_at: string
  updated_at: string
}

export interface QuestionFilters {
  topic_id?: number
  learning_path_id?: number
  type?: QuestionType
  category?: QuestionCategory
  difficulty?: number
  owner?: 'mine' | 'system'
  tag_id?: number
  q?: string
  status?: QuestionStatus
  ai_generation_id?: number
  /** Adds each question's options (with correctness) to the list. */
  include?: 'options'
  page?: number
}

export const QUESTION_TYPES: { value: QuestionType; label: string }[] = [
  { value: 'single_choice', label: 'Single choice' },
  { value: 'multi_choice', label: 'Multiple choice' },
  { value: 'true_false', label: 'True / false' },
  { value: 'short_answer', label: 'Short answer' },
  { value: 'long_answer', label: 'Long answer' },
  { value: 'coding', label: 'Coding' },
]

export const QUESTION_CATEGORIES: { value: QuestionCategory; label: string }[] = [
  { value: 'concept', label: 'Concept' },
  { value: 'practical', label: 'Practical' },
  { value: 'scenario', label: 'Scenario' },
  { value: 'debugging', label: 'Debugging' },
  { value: 'architecture', label: 'Architecture' },
  { value: 'interview', label: 'Interview' },
  { value: 'problem_solving', label: 'Problem solving' },
  { value: 'communication', label: 'Communication' },
]

export const DIFFICULTIES = [
  { value: 1, label: '1 · Easy' },
  { value: 2, label: '2' },
  { value: 3, label: '3 · Medium' },
  { value: 4, label: '4' },
  { value: 5, label: '5 · Hard' },
]

export const CHOICE_TYPES: QuestionType[] = ['single_choice', 'multi_choice', 'true_false']
export const hasOptions = (type: QuestionType) => CHOICE_TYPES.includes(type)

export const typeLabel = (t: QuestionType) => QUESTION_TYPES.find((x) => x.value === t)?.label ?? t
export const categoryLabel = (c: QuestionCategory) => QUESTION_CATEGORIES.find((x) => x.value === c)?.label ?? c
