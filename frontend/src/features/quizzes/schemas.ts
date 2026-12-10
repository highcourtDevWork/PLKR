import * as z from 'zod'

// Mirror app/Http/Requests/V1/Quizzes/QuizSettingsRules.php. The form works in minutes; the API in seconds.

const optionalDifficulty = z.number().int().min(1).max(5).nullable().or(z.nan().transform(() => null))

export const quizSettingsSchema = z
  .object({
    scope_type: z.enum(['topic', 'module', 'learning_path', 'weekly_plan']),
    scope_id: z.number().int().positive('Choose what to quiz yourself on.'),
    mode: z.enum(['practice', 'assessment']),
    question_count: z.number({ error: 'Enter a number.' }).int().min(1, 'At least 1 question.').max(50, 'At most 50 questions.'),
    time_limit_minutes: z.number().int().min(1, 'At least 1 minute.').max(240, 'At most 240 minutes.').nullable().or(z.nan().transform(() => null)),
    difficulty_min: optionalDifficulty,
    difficulty_max: optionalDifficulty,
    types: z.array(z.enum(['single_choice', 'multi_choice', 'true_false', 'short_answer', 'long_answer', 'coding'])),
  })
  .refine((s) => s.difficulty_min == null || s.difficulty_max == null || s.difficulty_max >= s.difficulty_min, {
    path: ['difficulty_max'],
    message: 'The highest difficulty must be at least the lowest.',
  })

export const savedQuizSchema = quizSettingsSchema.and(z.object({ title: z.string().trim().min(1, 'Enter a title.').max(150) }))

export type QuizSettingsInput = z.input<typeof quizSettingsSchema>
export type QuizSettingsValues = z.output<typeof quizSettingsSchema>
export type SavedQuizInput = z.input<typeof savedQuizSchema>
export type SavedQuizValues = z.output<typeof savedQuizSchema>

/** The request body for POST /quiz-attempts and /quizzes. */
export function toSettingsPayload(v: QuizSettingsValues) {
  return {
    scope_type: v.scope_type,
    scope_id: v.scope_id,
    mode: v.mode,
    question_count: v.question_count,
    time_limit_seconds: v.mode === 'assessment' && v.time_limit_minutes ? v.time_limit_minutes * 60 : null,
    difficulty_min: v.difficulty_min,
    difficulty_max: v.difficulty_max,
    types: v.types.length ? v.types : null,
  }
}
export type QuizSettingsPayload = ReturnType<typeof toSettingsPayload>
