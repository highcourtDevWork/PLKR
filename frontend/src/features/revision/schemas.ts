import * as z from 'zod'

// Mirror app/Http/Requests/V1/Revision/FlashcardRequest.php and NoteFlashcardsRequest.php.

const hint = z
  .string()
  .trim()
  .max(255)
  .transform((v) => (v === '' ? null : v))
  .nullable()

const cardFields = {
  front: z.string().trim().min(1, 'Write the front of the card.').max(10000),
  back: z.string().trim().min(1, 'Write the back of the card.').max(10000),
  hint,
}

export const flashcardSchema = z.object({
  ...cardFields,
  topic_id: z.number().int().nullable(),
})

export type FlashcardInput = z.input<typeof flashcardSchema>
export type FlashcardPayload = z.output<typeof flashcardSchema>

export const noteFlashcardsSchema = z.object({
  cards: z.array(z.object(cardFields)).min(1, 'Add at least one card.').max(50, 'At most 50 cards at a time.'),
})

export type NoteFlashcardsInput = z.input<typeof noteFlashcardsSchema>
export type NoteFlashcardsPayload = z.output<typeof noteFlashcardsSchema>
