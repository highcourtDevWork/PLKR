import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { FormProvider, useForm } from 'react-hook-form'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/fields'
import { Modal } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { applyServerErrors } from '@/lib/errors'
import { useCreateQuiz, useUpdateQuiz } from '../hooks/useQuizzes'
import { savedQuizSchema, toSettingsPayload, type SavedQuizInput, type SavedQuizValues } from '../schemas'
import type { Quiz } from '../types'
import { QuizSettingsFields } from './QuizSettingsFields'

/** Create or edit a saved quiz. Render only while open, so each opening starts fresh. */
export function SavedQuizModal({ quiz, onClose }: { quiz?: Quiz; onClose: () => void }) {
  const create = useCreateQuiz()
  const update = useUpdateQuiz()
  const [error, setError] = useState<string | null>(null)
  const form = useForm<SavedQuizInput, unknown, SavedQuizValues>({
    resolver: zodResolver(savedQuizSchema),
    defaultValues: {
      title: quiz?.title ?? '',
      scope_type: quiz?.scope.type ?? 'learning_path',
      scope_id: quiz?.scope.id ?? 0,
      mode: quiz?.mode ?? 'practice',
      question_count: quiz?.question_count ?? 10,
      time_limit_minutes: quiz?.time_limit_seconds ? Math.round(quiz.time_limit_seconds / 60) : null,
      difficulty_min: quiz?.difficulty_min ?? null,
      difficulty_max: quiz?.difficulty_max ?? null,
      types: quiz?.types ?? [],
    },
  })

  const onSubmit = form.handleSubmit((values) => {
    setError(null)
    const input = { ...toSettingsPayload(values), title: values.title }
    const options = { onSuccess: onClose, onError: (e: unknown) => setError(applyServerErrors(e, form.setError)) }
    if (quiz) update.mutate({ id: quiz.id, input }, options)
    else create.mutate(input, options)
  })

  return (
    <Modal open title={quiz ? 'Edit saved quiz' : 'New saved quiz'} onClose={onClose}>
      <FormProvider {...form}>
        <form noValidate className="space-y-5" onSubmit={onSubmit}>
          {error && <Alert>{error}</Alert>}
          <TextField label="Title" error={form.formState.errors.title?.message} {...form.register('title')} />
          <QuizSettingsFields initialScope={quiz?.scope} />
          <p className="text-xs text-slate-500">Each attempt draws new random questions from the scope.</p>
          <div className="flex justify-end gap-3">
            <Button variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" loading={create.isPending || update.isPending}>
              {quiz ? 'Save' : 'Create quiz'}
            </Button>
          </div>
        </form>
      </FormProvider>
    </Modal>
  )
}
