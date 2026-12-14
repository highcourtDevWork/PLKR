/** Mirrors App\Http\Resources\V1\Interviews\* (docs/api/interviews.md). */
import type { CodeLanguage } from '@/features/workspace/types'

export type InterviewTrack =
  | 'php' | 'laravel' | 'mysql' | 'javascript' | 'react' | 'typescript' | 'dsa' | 'rest_api'
  | 'system_design' | 'architecture' | 'devops' | 'security' | 'testing' | 'problem_solving' | 'communication' | 'mixed'
export type Seniority = 'junior' | 'mid' | 'senior'
export type InterviewStatus = 'in_progress' | 'evaluating' | 'completed'

export interface InterviewSettings {
  question_count: number
  follow_up_depth: number
  duration_minutes: number
  include_coding: boolean
  learning_path_ids: number[]
}

export interface InterviewProfile {
  id: number
  name: string
  track: InterviewTrack
  track_label: string
  seniority: Seniority
  /** A real upcoming interview (YYYY-MM-DD). */
  target_date: string | null
  settings: InterviewSettings
  sessions_count?: number
  created_at: string
  updated_at: string
}

export interface InterviewTurn {
  id: number
  position: number
  kind: 'question' | 'follow_up'
  prompt: string
  is_coding: boolean
  code_language: CodeLanguage | null
  answer_text: string | null
  code: string | null
  time_complexity: string | null
  space_complexity: string | null
  answered_at: string | null
  topic: { id: number; title: string } | null
  /** Hidden (null) until the report is written. */
  score: number | null
  evaluation: { feedback: string; strengths: string[]; gaps: string[] } | null
}

export interface InterviewReport {
  closing: string | null
  answered: number
  asked: number
  weak_topics: { topic_id: number; title: string | null; average: number }[]
  rubric: { correctness: number; depth: number; communication: number; problem_solving: number } | null
  summary: string
  strengths: string[]
  weaknesses: string[]
  recommendations: string[]
}

export interface InterviewSession {
  id: number
  track: InterviewTrack
  track_label: string
  seniority: Seniority
  status: InterviewStatus
  profile?: { id: number; name: string } | null
  settings: InterviewSettings
  started_at: string
  expires_at: string
  ended_at: string | null
  server_now: string
  /** 0-100, from the per-answer scores. */
  overall_score: number | null
  report: InterviewReport | null
  /** Detail only. */
  current_turn_id?: number | null
  turns?: InterviewTurn[]
}

export interface AnswerInput {
  answer_text?: string | null
  code?: string | null
  code_language?: CodeLanguage | null
  time_complexity?: string | null
  space_complexity?: string | null
}

export const TRACKS: { value: InterviewTrack; label: string; coding: boolean; keywords: string[] }[] = [
  { value: 'php', label: 'PHP', coding: true, keywords: ['php'] },
  { value: 'laravel', label: 'Laravel', coding: false, keywords: ['laravel'] },
  { value: 'mysql', label: 'MySQL & databases', coding: false, keywords: ['mysql', 'sql', 'database'] },
  { value: 'javascript', label: 'JavaScript', coding: true, keywords: ['javascript'] },
  { value: 'react', label: 'React', coding: false, keywords: ['react'] },
  { value: 'typescript', label: 'TypeScript', coding: false, keywords: ['typescript'] },
  { value: 'dsa', label: 'Data structures & algorithms', coding: true, keywords: ['dsa', 'algorithm', 'data structure'] },
  { value: 'rest_api', label: 'REST APIs & HTTP', coding: false, keywords: ['api', 'http'] },
  { value: 'system_design', label: 'System design', coding: false, keywords: ['system design'] },
  { value: 'architecture', label: 'Architecture & design patterns', coding: false, keywords: ['architecture', 'pattern'] },
  { value: 'devops', label: 'DevOps & cloud', coding: false, keywords: ['devops', 'cloud', 'docker'] },
  { value: 'security', label: 'Web security', coding: false, keywords: ['security', 'owasp'] },
  { value: 'testing', label: 'Software testing', coding: false, keywords: ['testing'] },
  { value: 'problem_solving', label: 'Real-world problem solving', coding: true, keywords: [] },
  { value: 'communication', label: 'Communication & HR', coding: false, keywords: ['english', 'communication'] },
  { value: 'mixed', label: 'Mixed full-stack', coding: false, keywords: [] },
]

export const trackInfo = (value: InterviewTrack) => TRACKS.find((t) => t.value === value) ?? TRACKS[0]

export const SENIORITIES: { value: Seniority; label: string }[] = [
  { value: 'junior', label: 'Junior' },
  { value: 'mid', label: 'Mid' },
  { value: 'senior', label: 'Senior' },
]
