/** Mirrors App\Http\Resources\V1\UserResource (docs/api/auth.md). */
export interface User {
  id: number
  name: string
  email: string
  timezone: string
  desired_retention: number
  daily_new_limit: number
  daily_review_limit: number
  ai_use_notes_context: boolean
  /** ISO weekdays (1 = Monday ... 7 = Sunday), sorted. Default [6, 7]. */
  study_weekdays: number[]
  study_minutes_per_day: number
  settings: Record<string, unknown>
  created_at: string
}
