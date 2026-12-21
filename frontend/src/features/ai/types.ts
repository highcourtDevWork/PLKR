/** Mirrors app/Http/Resources/V1/Ai and the AI controllers (docs/api/ai.md). */
import type { Note } from '@/features/notes/types'
import type { QuestionType } from '@/features/questions/types'

export type ExplainLevel = 'eli5' | 'beginner' | 'intermediate' | 'advanced'
export type AiPurpose = 'assistant' | 'explain' | 'tutor'
export type AiContextType = 'topic' | 'note'
export type AiMessageRole = 'user' | 'assistant'
export type RequestableGenerationKind = 'questions' | 'notes' | 'flashcards' | 'examples'
export type AiGenerationKind = RequestableGenerationKind | 'explain' | 'evaluation' | 'coach' | 'diagram' | 'code_review' | 'interview' | 'interview_report' | 'english_feedback'
export type AiGenerationStatus = 'queued' | 'running' | 'succeeded' | 'failed'
export type FinishReason = 'stop' | 'length' | 'content_filter' | 'tool_calls' | 'continue' | 'error' | 'cancelled' | 'unknown'

export interface AiMessage {
  id: number
  role: AiMessageRole
  /** Markdown. */
  content: string
  /** null on user messages. */
  input_tokens: number | null
  output_tokens: number | null
  finish_reason: FinishReason | null
  created_at: string
}

export interface AiConversation {
  id: number
  purpose: AiPurpose
  /** null until the first message sets it. */
  title: string | null
  context_type: AiContextType | null
  context_id: number | null
  /** null when there is no context or the topic/note was deleted (context_type/context_id keep the old reference). */
  context: { type: AiContextType; id: number; title: string } | null
  provider: string
  model: string
  /** GET /ai/conversations/{id} only: the newest 100, oldest first. */
  messages?: AiMessage[]
  created_at: string
  updated_at: string
}

/** `output` by kind, once succeeded. */
export interface AiGenerationOutput {
  question_ids?: number[]
  flashcard_ids?: number[]
  note_id?: number | null
  explanation?: string
  attempt_id?: number
  graded_answer_ids?: number[]
}

export interface AiGeneration {
  id: number
  kind: AiGenerationKind
  status: AiGenerationStatus
  topic_id: number | null
  /** null when there is no topic or it was deleted. */
  topic: { id: number; title: string } | null
  subject_type: string | null
  subject_id: number | null
  /** The validated request params plus `prompt` (template version). */
  params: Record<string, unknown>
  /** null until succeeded. */
  output: AiGenerationOutput | null
  /** Readable message when failed. */
  error: string | null
  provider: string
  model: string
  input_tokens: number
  output_tokens: number
  created_at: string
  completed_at: string | null
}

export interface AiUsage {
  configured: boolean
  provider: string
  model: string
  tokens_today: number
  daily_budget: number
  remaining: number
  resets_at: string
}

export interface ExplainResult {
  /** Markdown. */
  explanation: string
  note: Note | null
  generation_id: number
  input_tokens: number
  output_tokens: number
}

export type GenerationParams =
  | { kind: 'questions'; params: { count: number; difficulty: number; types: QuestionType[]; focus?: string | null } }
  | { kind: 'flashcards'; params: { count: number } }
  | { kind: 'notes' | 'examples'; params: { focus: string | null } }

export type GenerationRequest = GenerationParams & { topic_id: number }

export const EXPLAIN_LEVELS: { value: ExplainLevel; label: string; hint: string }[] = [
  { value: 'eli5', label: 'Like I’m five', hint: 'Plain words and an everyday analogy' },
  { value: 'beginner', label: 'Beginner', hint: 'No prior knowledge assumed' },
  { value: 'intermediate', label: 'Intermediate', hint: 'Assumes the basics' },
  { value: 'advanced', label: 'Advanced', hint: 'Trade-offs, edge cases, internals' },
]

export const PURPOSES: { value: AiPurpose; label: string; hint: string }[] = [
  { value: 'assistant', label: 'Assistant', hint: 'General study help' },
  { value: 'explain', label: 'Explain', hint: 'Step-by-step explanations' },
  { value: 'tutor', label: 'Tutor', hint: 'Asks you questions and gives hints instead of answers' },
]

export const GENERATION_KINDS: { value: RequestableGenerationKind; label: string; hint: string }[] = [
  { value: 'questions', label: 'Questions', hint: 'For the question bank, after your review' },
  { value: 'flashcards', label: 'Flashcards', hint: 'Added to your revision right away' },
  { value: 'notes', label: 'Study notes', hint: 'One note on this topic' },
  { value: 'examples', label: 'Examples', hint: 'One note with practical examples' },
]

export const purposeLabel = (p: AiPurpose) => PURPOSES.find((x) => x.value === p)?.label ?? p
export const levelLabel = (l: ExplainLevel) => EXPLAIN_LEVELS.find((x) => x.value === l)?.label ?? l
export const isActive = (g: Pick<AiGeneration, 'status'>) => g.status === 'queued' || g.status === 'running'
