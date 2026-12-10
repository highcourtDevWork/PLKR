/** Mirrors App\Http\Resources\V1\Weekend\WeeklyPlanResource (docs/api/weekend.md). */
import type { TopicStatus } from '@/features/learning-paths/types'

export type PlanDay = 'learn' | 'practice'
export type PlanReason = 'new' | 'continue' | 'carry_over' | 'weak'
export type PlanStatus = 'active' | 'completed'

export interface StudyDay {
  date: string // YYYY-MM-DD, the user's local date
  weekday: string // lower-case English day name
}

export interface WeekInfo {
  week_start: string
  week_end: string
  learn_days: StudyDay[]
  practice_day: StudyDay
}

export interface PlanTopic {
  id: number
  topic_id: number
  title: string | null
  summary: string | null
  estimated_minutes: number | null
  module: { id: number; title: string } | null
  learning_path: { id: number; title: string } | null
  is_deleted: boolean
  day: PlanDay
  reason: PlanReason
  status: TopicStatus
  /** Approved questions on the topic and its subtopics: what the weekly assessment can draw. */
  question_count: number
}

export interface PlanAssessment {
  attempt_id: number
  status: 'in_progress' | 'submitted' | 'graded'
  question_count: number
  correct_count: number | null
  percentage: number | null
  expires_at: string | null
}

export type RecommendationType = 'carry_over' | 'revise' | 'add_questions' | 'take_assessment' | 'keep_going'

export interface WeekReport {
  week_start: string
  topics_planned: number
  topics_completed: number
  assessment: { attempt_id: number; status: string; score_percent: number | null; correct_count: number | null; question_count: number } | null
  previous_score_percent: number | null
  reviews: { count: number; again: number }
  answers: number
  topics: { topic_id: number; title: string | null; day: PlanDay; reason: PlanReason; completed: boolean; answered: number; accuracy: number | null; question_count: number }[]
  weak_topics: { topic_id: number; title: string | null; accuracy: number }[]
  recommendations: { type: RecommendationType; topic_id: number | null; text: string }[]
}

export interface WeeklyPlan extends WeekInfo {
  id: number
  status: PlanStatus
  learning_paths: { id: number; title: string }[]
  /** Detail only. */
  topics?: PlanTopic[]
  /** History list only. */
  topic_count?: number
  assessment: PlanAssessment | null
  report: WeekReport | null
  coach_summary: string | null
  completed_at: string | null
  created_at: string
}

export interface CurrentWeek {
  data: WeeklyPlan | null
  meta: WeekInfo & { study_minutes_per_day: number }
}
