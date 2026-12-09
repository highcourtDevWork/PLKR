import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { Button } from '@/components/ui/Button'
import { SelectField, TextareaField, TextField } from '@/components/ui/fields'
import { Modal } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { DIFFICULTIES, QUESTION_TYPES } from '@/features/questions/types'
import { toApiError } from '@/lib/errors'
import { aiErrorMessage } from '../errors'
import { useStartGeneration } from '../hooks/useAi'
import { generationSchema, type GenerationInput } from '../schemas'
import { GENERATION_KINDS, type AiGeneration, type GenerationRequest } from '../types'

function toRequest(topicId: number, v: GenerationInput): GenerationRequest {
  if (v.kind === 'questions') {
    return {
      kind: 'questions',
      topic_id: topicId,
      params: { count: v.count, difficulty: v.difficulty, types: v.types, ...(v.focus ? { focus: v.focus } : {}) },
    }
  }
  if (v.kind === 'flashcards') return { kind: 'flashcards', topic_id: topicId, params: { count: v.count } }
  return { kind: v.kind, topic_id: topicId, params: { focus: v.focus || null } }
}

const FIELDS = ['kind', 'count', 'difficulty', 'types', 'focus'] as const

/** "Generate ✦" on a topic: queues a generation and hands it to the page, which shows its progress. */
export function GenerateModal({
  topic,
  onStarted,
  onClose,
}: {
  topic: { id: number; title: string }
  onStarted: (generation: AiGeneration) => void
  onClose: () => void
}) {
  const start = useStartGeneration()
  const [formError, setFormError] = useState<string | null>(null)
  const form = useForm<GenerationInput>({
    resolver: zodResolver(generationSchema),
    defaultValues: { kind: 'questions', count: 5, difficulty: 3, types: ['single_choice', 'short_answer'], focus: '' },
  })
  const { errors } = form.formState
  const kind = useWatch({ control: form.control, name: 'kind' })

  const onSubmit = form.handleSubmit((values) => {
    setFormError(null)
    start.mutate(toRequest(topic.id, values), {
      onSuccess: (generation) => {
        onStarted(generation)
        onClose()
      },
      onError: (error) => {
        const e = toApiError(error)
        if (e.status !== 422) return setFormError(aiErrorMessage(error))
        // Errors on params are keyed params.count, params.types.0, …; topic_id has no field here.
        const unplaced: string[] = []
        for (const [key, messages] of Object.entries(e.errors)) {
          const field = FIELDS.find((f) => key.replace(/^params\./, '').replace(/\.\d+$/, '') === f)
          if (field) form.setError(field, { type: 'server', message: messages[0] })
          else unplaced.push(messages[0])
        }
        if (unplaced.length > 0 || Object.keys(e.errors).length === 0) setFormError(unplaced[0] ?? e.message)
      },
    })
  })

  return (
    <Modal open title={`Generate for “${topic.title}”`} onClose={onClose}>
      <form noValidate onSubmit={onSubmit} className="space-y-5">
        {formError && <Alert>{formError}</Alert>}

        <fieldset>
          <legend className="mb-2 text-sm font-medium">What to generate</legend>
          <div className="grid gap-2 sm:grid-cols-2">
            {GENERATION_KINDS.map((k) => (
              <label
                key={k.value}
                className="flex cursor-pointer items-start gap-2 rounded-md px-3 py-2 text-sm ring-1 ring-slate-300 has-checked:bg-indigo-50 has-checked:ring-indigo-500 dark:ring-slate-700 dark:has-checked:bg-indigo-950"
              >
                <input type="radio" value={k.value} className="mt-0.5" {...form.register('kind')} />
                <span>
                  <span className="block font-medium">{k.label}</span>
                  <span className="block text-xs text-slate-500 dark:text-slate-400">{k.hint}</span>
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        {(kind === 'questions' || kind === 'flashcards') && (
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField
              label={kind === 'questions' ? 'Number of questions' : 'Number of flashcards'}
              type="number"
              min={1}
              max={kind === 'questions' ? 10 : 20}
              hint={kind === 'questions' ? '1–10' : '1–20'}
              error={errors.count?.message}
              {...form.register('count', { valueAsNumber: true })}
            />
            {kind === 'questions' && (
              <SelectField label="Difficulty" error={errors.difficulty?.message} {...form.register('difficulty', { valueAsNumber: true })}>
                {DIFFICULTIES.map((d) => (
                  <option key={d.value} value={d.value}>
                    {d.label}
                  </option>
                ))}
              </SelectField>
            )}
          </div>
        )}

        {kind === 'questions' && (
          <fieldset>
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <legend className="text-sm font-medium">Answer formats</legend>
              <div className="flex flex-wrap gap-1.5">
                <button
                  type="button"
                  onClick={() => form.setValue('types', ['short_answer', 'long_answer'], { shouldValidate: true })}
                  className="rounded px-2 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-indigo-300 hover:bg-indigo-50 dark:text-indigo-300 dark:ring-indigo-700 dark:hover:bg-indigo-950"
                >
                  Text-only
                </button>
                <button
                  type="button"
                  onClick={() => {
                    form.setValue('types', ['short_answer', 'long_answer'], { shouldValidate: true })
                    if (!form.getValues('focus').trim()) {
                      form.setValue('focus', 'English grammar, vocabulary usage, sentence rewriting, and professional writing', { shouldValidate: true })
                    }
                  }}
                  className="rounded px-2 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-indigo-300 hover:bg-indigo-50 dark:text-indigo-300 dark:ring-indigo-700 dark:hover:bg-indigo-950"
                >
                  English text practice
                </button>
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              {QUESTION_TYPES.map((t) => (
                <label key={t.value} className="flex items-center gap-2 text-sm">
                  <input type="checkbox" value={t.value} className="rounded" {...form.register('types')} />
                  {t.label}
                </label>
              ))}
            </div>
            {errors.types && <p className="mt-1.5 text-xs text-red-600 dark:text-red-400">{errors.types.message}</p>}
          </fieldset>
        )}

        {(kind === 'questions' || kind === 'notes' || kind === 'examples') && (
          <TextareaField
            label="Focus (optional)"
            rows={kind === 'questions' ? 2 : 3}
            hint={
              kind === 'questions'
                ? 'Optional guidance, e.g. “English grammar and sentence correction” or “business email writing”.'
                : 'What to concentrate on, e.g. “common mistakes” or “real-world use in Laravel”.'
            }
            error={errors.focus?.message}
            {...form.register('focus')}
          />
        )}

        <p className="text-xs text-slate-500 dark:text-slate-400">
          {kind === 'questions'
            ? 'Generated questions wait for your review before they are used in quizzes.'
            : 'Runs in the background; you can keep working. If anything is invalid, nothing is created.'}
        </p>

        <div className="flex justify-end gap-3">
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" loading={start.isPending}>
            Generate
          </Button>
        </div>
      </form>
    </Modal>
  )
}
