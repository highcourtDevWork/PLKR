import * as z from 'zod'

// Mirror app/Http/Requests/V1/Questions/QuestionRequest.php, including the per-type option rules.

const optionalText = (max: number) =>
  z
    .string()
    .trim()
    .max(max)
    .transform((v) => (v === '' ? null : v))
    .nullable()

export const questionSchema = z
  .object({
    topic_id: z.number({ error: 'Choose a topic.' }).int().nullable().refine((v) => v !== null, 'Choose a topic.'),
    type: z.enum(['single_choice', 'multi_choice', 'true_false', 'short_answer', 'long_answer', 'coding']),
    category: z.enum(['concept', 'practical', 'scenario', 'debugging', 'architecture', 'interview', 'problem_solving', 'communication']),
    difficulty: z.number().int().min(1).max(5),
    stem: z.string().trim().min(1, 'Write the question.').max(10000),
    expected_answer: optionalText(100000),
    explanation: optionalText(10000),
    references: z
      .array(
        z.object({
          title: z.string().trim().min(1, 'Enter a title.').max(200),
          url: z.url({ protocol: /^https?$/, error: 'Enter a full http(s) link.' }).max(2048),
        }),
      )
      .max(10),
    code_language: optionalText(32),
    starter_code: optionalText(20000),
    // Users can set draft, approved or archived. pending_review and rejected (AI questions) are only kept as the
    // current value so an edit doesn't silently approve; the editor leaves them out of the PATCH.
    status: z.enum(['draft', 'approved', 'archived', 'pending_review', 'rejected']),
    options: z
      .array(
        z.object({
          body: z.string().trim().min(1, 'Enter the option text.').max(2000),
          is_correct: z.boolean(),
          explanation: optionalText(2000),
        }),
      )
      .max(10),
    tag_ids: z.array(z.number().int()).max(20),
  })
  .superRefine((q, ctx) => {
    const choice = ['single_choice', 'multi_choice', 'true_false'].includes(q.type)
    const correct = q.options.filter((o) => o.is_correct).length
    const message = !choice
      ? null
      : q.type === 'true_false' && q.options.length !== 2
        ? 'A true/false question has exactly 2 options.'
        : q.options.length < 2
          ? 'Add at least 2 options.'
          : q.type !== 'multi_choice' && correct !== 1
            ? 'Mark exactly 1 option as correct.'
            : correct < 1
              ? 'Mark at least 1 option as correct.'
              : null
    if (message) ctx.addIssue({ code: 'custom', path: ['options'], message })
  })

export type QuestionInput = z.input<typeof questionSchema>
export type QuestionPayload = z.output<typeof questionSchema>
