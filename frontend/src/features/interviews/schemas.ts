import * as z from 'zod'

// Mirrors App\Services\Interviews\InterviewSettings::rules and InterviewProfileRequest.
export const interviewSetupSchema = z
  .object({
    track: z.enum(['php', 'laravel', 'mysql', 'javascript', 'react', 'typescript', 'dsa', 'rest_api', 'system_design', 'architecture', 'devops', 'security', 'testing', 'problem_solving', 'communication', 'mixed']),
    seniority: z.enum(['junior', 'mid', 'senior']),
    question_count: z.number('Enter a number.').int().min(1).max(10),
    follow_up_depth: z.number('Enter a number.').int().min(0).max(3),
    duration_minutes: z.number('Enter a number.').int().min(10).max(90),
    include_coding: z.boolean(),
    learning_path_ids: z.array(z.number().int()).max(3, 'Choose up to 3 paths.'),
    save_profile: z.boolean(),
    name: z.string().max(150),
    target_date: z.string(),
  })
  .refine((v) => !v.save_profile || v.name.trim() !== '', { path: ['name'], message: 'Name the profile.' })

export type InterviewSetupInput = z.infer<typeof interviewSetupSchema>
