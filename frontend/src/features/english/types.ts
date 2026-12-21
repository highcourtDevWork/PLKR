/** Mirrors app/Http/Resources/V1/English (docs/api/english.md). */

export type VocabularyDomain = 'it' | 'professional' | 'interview'
export type VocabularyStatus = 'new' | 'learning' | 'known'
export type PracticeKind = 'sentence' | 'paragraph' | 'email' | 'speaking' | 'interview'

export interface VocabularyWord {
  id: number
  word: string
  part_of_speech: string
  cefr_level: string
  domain: VocabularyDomain
  ipa: string
  definition: string
  example: string
  /** null: not met yet. */
  status: VocabularyStatus | null
}

export interface DailyWords {
  data: VocabularyWord[]
  /** remaining: words the user has not met yet. */
  meta: { date: string; remaining: number }
}

export interface PracticePrompt {
  id: number
  kind: PracticeKind
  title: string
  level: 'beginner' | 'intermediate' | 'advanced'
  /** Markdown. */
  body: string
  /** The user's own; only in the prompt list. */
  submissions_count?: number
}

export interface EnglishFeedback {
  /** 1-5 each. */
  ratings: { grammar: number; vocabulary: number; clarity: number; tone: number }
  summary: string
  corrected_text: string
  corrections: { original: string; corrected: string; reason: string }[]
  strengths: string[]
  improvements: string[]
}

export interface PracticeSubmission {
  id: number
  kind: PracticeKind
  /** null: the user's own text. */
  prompt: PracticePrompt | null
  response_text: string
  is_spoken: boolean
  /** 0-100; null until there is feedback. */
  score: number | null
  feedback: EnglishFeedback | null
  evaluated_at: string | null
  created_at: string
}

export interface SubmissionInput {
  practice_prompt_id?: number
  kind: PracticeKind
  response_text: string
  is_spoken: boolean
}

/** Mirrors PracticeSubmissionRequest. */
export const MIN_TEXT = 10
export const MAX_TEXT = 3000

export const PRACTICE_KINDS: { value: PracticeKind; label: string; description: string; spoken: boolean }[] = [
  { value: 'sentence', label: 'Sentences', description: 'Grammar in short sentences', spoken: false },
  { value: 'paragraph', label: 'Paragraphs', description: 'Explain, compare and tell a story', spoken: false },
  { value: 'email', label: 'Work emails', description: 'Requests, bad news and replies', spoken: false },
  { value: 'speaking', label: 'Speaking', description: 'Talk for one or two minutes', spoken: true },
  { value: 'interview', label: 'Interview answers', description: 'Common HR and project questions', spoken: true },
]

export const DOMAIN_LABELS: Record<VocabularyDomain, string> = { it: 'IT', professional: 'Professional', interview: 'Interview' }
export const ENGLISH_PATH_TITLE = 'English for software developers'
