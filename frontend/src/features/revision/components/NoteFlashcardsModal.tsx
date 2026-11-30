import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { Button } from '@/components/ui/Button'
import { TextareaField, TextField } from '@/components/ui/fields'
import { Modal } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { IconButton } from '@/features/learning-paths/components/IconButton'
import { applyServerErrors } from '@/lib/errors'
import { useCreateNoteFlashcards } from '../hooks/useRevision'
import { noteFlashcardsSchema, type NoteFlashcardsInput, type NoteFlashcardsPayload } from '../schemas'

const MAX_CARDS = 50
const blank = () => ({ front: '', back: '', hint: '' })

/** "Make flashcards" from a note: write 1–50 front/back pairs. They are filed under the note's topic and enrolled. */
export function NoteFlashcardsModal({ noteId, onClose, onCreated }: { noteId: number; onClose: () => void; onCreated: (count: number) => void }) {
  const create = useCreateNoteFlashcards()
  const [error, setError] = useState<string | null>(null)
  const form = useForm<NoteFlashcardsInput, unknown, NoteFlashcardsPayload>({
    resolver: zodResolver(noteFlashcardsSchema),
    defaultValues: { cards: [blank()] },
  })
  const cards = useFieldArray({ control: form.control, name: 'cards' })
  const { errors } = form.formState

  const onSubmit = form.handleSubmit((values) => {
    setError(null)
    create.mutate(
      { noteId, input: values },
      {
        onSuccess: (created) => onCreated(created.length),
        onError: (e) => setError(applyServerErrors(e, form.setError)),
      },
    )
  })

  return (
    <Modal open title="Make flashcards" onClose={onClose}>
      {/* The modal is portaled, but React events still bubble to an enclosing form (the note editor): stop them here. */}
      <form
        noValidate
        onSubmit={(e) => {
          e.stopPropagation()
          void onSubmit(e)
        }}
        onChange={(e) => e.stopPropagation()}
        className="space-y-4"
      >
        <p className="text-sm text-slate-500 dark:text-slate-400">Turn the key points of this note into cards. They go into your revision right away.</p>
        {error && <Alert>{error}</Alert>}
        {(errors.cards?.message ?? errors.cards?.root?.message) && <Alert>{errors.cards?.message ?? errors.cards?.root?.message}</Alert>}

        <ol className="max-h-[55vh] space-y-4 overflow-y-auto pr-1">
          {cards.fields.map((field, i) => (
            <li key={field.id} className="space-y-2 rounded-md p-3 ring-1 ring-slate-200 dark:ring-slate-800">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Card {i + 1}</span>
                {cards.fields.length > 1 && (
                  <IconButton label={`Remove card ${i + 1}`} onClick={() => cards.remove(i)}>
                    ✕
                  </IconButton>
                )}
              </div>
              <TextareaField label={`Card ${i + 1} front`} rows={2} error={errors.cards?.[i]?.front?.message} {...form.register(`cards.${i}.front`)} />
              <TextareaField label={`Card ${i + 1} back`} rows={2} error={errors.cards?.[i]?.back?.message} {...form.register(`cards.${i}.back`)} />
              <TextField label={`Card ${i + 1} hint (optional)`} maxLength={255} error={errors.cards?.[i]?.hint?.message} {...form.register(`cards.${i}.hint`)} />
            </li>
          ))}
        </ol>

        <div className="flex flex-wrap items-center justify-between gap-3">
          <Button variant="ghost" disabled={cards.fields.length >= MAX_CARDS} onClick={() => cards.append(blank())}>
            + Add card
          </Button>
          <div className="flex gap-3">
            <Button variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" loading={create.isPending}>
              Create {cards.fields.length === 1 ? 'card' : `${cards.fields.length} cards`}
            </Button>
          </div>
        </div>
      </form>
    </Modal>
  )
}
