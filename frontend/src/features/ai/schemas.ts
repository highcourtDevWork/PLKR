import * as z from 'zod'

// Mirror app/Http/Requests/V1/Ai/* and the PATCH / messages rules in docs/api/ai.md.

export const renameSchema = z.object({
  title: z.string().trim().min(1, 'Enter a title.').max(200),
})
export type RenameInput = z.output<typeof renameSchema>

export const MESSAGE_MAX = 10000

/**
 * One flat form for every kind; the per-kind rules (StoreGenerationRequest) are checked in superRefine
 * and GenerateModal's toRequest() builds the { kind, topic_id, params } payload.
 */
export const generationSchema = z
  .object({
    kind: z.enum(['questions', 'flashcards', 'notes', 'examples']),
    // Only checked for questions and flashcards (below); an emptied, hidden field must not block notes.
    count: z.number().or(z.nan()),
    difficulty: z.number().int().min(1).max(5),
    types: z.array(z.enum(['single_choice', 'multi_choice', 'true_false', 'short_answer', 'long_answer', 'coding'])),
    focus: z.string().trim().max(500, 'At most 500 characters.'),
  })
  .superRefine((v, ctx) => {
    if (v.kind === 'questions' && !(Number.isInteger(v.count) && v.count >= 1 && v.count <= 10)) ctx.addIssue({ code: 'custom', path: ['count'], message: 'Between 1 and 10 questions.' })
    if (v.kind === 'flashcards' && !(Number.isInteger(v.count) && v.count >= 1 && v.count <= 20)) ctx.addIssue({ code: 'custom', path: ['count'], message: 'Between 1 and 20 flashcards.' })
    if (v.kind === 'questions' && v.types.length === 0) ctx.addIssue({ code: 'custom', path: ['types'], message: 'Choose at least one answer format.' })
  })
export type GenerationInput = z.output<typeof generationSchema>
