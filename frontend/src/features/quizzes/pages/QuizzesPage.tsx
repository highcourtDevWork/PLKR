import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { FormProvider, useForm } from 'react-hook-form'
import { Link, useNavigate } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, Card, EmptyState, ErrorState } from '@/components/ui/states'
import { IconButton } from '@/features/learning-paths/components/IconButton'
import { applyServerErrors, toApiError } from '@/lib/errors'
import { QuizSettingsFields } from '../components/QuizSettingsFields'
import { SavedQuizModal } from '../components/SavedQuizModal'
import { useDeleteQuiz, useQuizzes, useStartAttempt } from '../hooks/useQuizzes'
import { quizSettingsSchema, toSettingsPayload, type QuizSettingsInput, type QuizSettingsValues } from '../schemas'
import { SCOPE_LABELS, type Quiz } from '../types'

function QuickQuiz() {
  const navigate = useNavigate()
  const start = useStartAttempt()
  const [error, setError] = useState<string | null>(null)
  const form = useForm<QuizSettingsInput, unknown, QuizSettingsValues>({
    resolver: zodResolver(quizSettingsSchema),
    defaultValues: {
      scope_type: 'learning_path',
      scope_id: 0,
      mode: 'practice',
      question_count: 10,
      time_limit_minutes: null,
      difficulty_min: null,
      difficulty_max: null,
      types: [],
    },
  })

  const onSubmit = form.handleSubmit((values) => {
    setError(null)
    start.mutate(toSettingsPayload(values), {
      onSuccess: (attempt) => navigate(`/quizzes/attempts/${attempt.id}`),
      onError: (e) => setError(applyServerErrors(e, form.setError)),
    })
  })

  return (
    <Card title="Quick quiz" description="Random approved questions from a path, module or topic: yours and the built-in ones.">
      <FormProvider {...form}>
        <form noValidate className="space-y-5" onSubmit={onSubmit}>
          {error && <Alert>{error}</Alert>}
          <QuizSettingsFields />
          <Button type="submit" loading={start.isPending}>
            Start quiz
          </Button>
        </form>
      </FormProvider>
    </Card>
  )
}

function SavedQuizzes() {
  const navigate = useNavigate()
  const { data: quizzes, isPending, isError, error, refetch } = useQuizzes()
  const start = useStartAttempt()
  const remove = useDeleteQuiz()
  const [editing, setEditing] = useState<Quiz | 'new' | null>(null)
  const [deleting, setDeleting] = useState<Quiz | null>(null)
  const [startError, setStartError] = useState<string | null>(null)

  const run = (quiz: Quiz) => {
    setStartError(null)
    start.mutate(
      { quiz_id: quiz.id },
      {
        onSuccess: (attempt) => navigate(`/quizzes/attempts/${attempt.id}`),
        onError: (e) => {
          const err = toApiError(e)
          setStartError(err.errors.scope_id?.[0] ?? err.message)
        },
      },
    )
  }

  return (
    <section className="space-y-3">
      <div className="flex items-center justify-between">
        <h2 className="text-base font-semibold">Saved quizzes</h2>
        <Button variant="secondary" onClick={() => setEditing('new')}>
          + New saved quiz
        </Button>
      </div>
      {startError && <Alert>{startError}</Alert>}

      {isPending ? (
        <div className="h-24 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : quizzes.length === 0 ? (
        <EmptyState title="No saved quizzes" description="Save a quiz you take often, like a weekly check of a whole path." />
      ) : (
        <ul className="divide-y divide-slate-200 rounded-xl bg-white border-[1.5px] border-slate-300 dark:divide-slate-800 dark:bg-slate-900 dark:border-slate-800">
          {quizzes.map((quiz) => (
            <li key={quiz.id} className="group flex flex-wrap items-center gap-3 p-4">
              <div className="min-w-0 flex-1">
                <p className="font-medium">{quiz.title}</p>
                <p className="text-xs text-slate-500 dark:text-slate-400">
                  {SCOPE_LABELS[quiz.scope.type]}: {quiz.scope.title ?? 'deleted'} · {quiz.question_count} questions
                  {quiz.time_limit_seconds ? ` · ${Math.round(quiz.time_limit_seconds / 60)} min` : ''} · taken {quiz.attempts_count ?? 0}×
                </p>
              </div>
              <Badge tone={quiz.mode === 'assessment' ? 'amber' : 'slate'}>{quiz.mode === 'assessment' ? 'Assessment' : 'Practice'}</Badge>
              <div className="flex gap-0.5 sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100">
                <IconButton label={`Edit ${quiz.title}`} onClick={() => setEditing(quiz)}>
                  ✎
                </IconButton>
                <IconButton label={`Delete ${quiz.title}`} onClick={() => setDeleting(quiz)}>
                  ✕
                </IconButton>
              </div>
              <Button onClick={() => run(quiz)} loading={start.isPending && start.variables && 'quiz_id' in start.variables && start.variables.quiz_id === quiz.id}>
                Start
              </Button>
            </li>
          ))}
        </ul>
      )}

      {editing && <SavedQuizModal quiz={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
      <ConfirmDialog
        open={!!deleting}
        title="Delete saved quiz?"
        message={deleting && `“${deleting.title}” will be deleted. Your past attempts stay in the history.`}
        loading={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) })}
      />
    </section>
  )
}

export default function QuizzesPage() {
  return (
    <div className="space-y-8">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">Quizzes</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Test yourself with questions from your paths.</p>
        </div>
        <Link to="/quizzes/history" className="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          Attempt history →
        </Link>
      </header>
      <QuickQuiz />
      <SavedQuizzes />
    </div>
  )
}
