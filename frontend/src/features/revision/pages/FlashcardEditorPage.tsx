import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/fields'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, ErrorState } from '@/components/ui/states'
import { useTopic } from '@/features/learning-paths/hooks/useLearningPaths'
import { Markdown } from '@/features/notes/components/Markdown'
import { MarkdownEditor } from '@/features/notes/components/MarkdownEditor'
import { TopicPicker, type PickedTopic } from '@/features/notes/components/TopicPicker'
import { applyServerErrors, toApiError } from '@/lib/errors'
import { StateBadge } from '../components/badges'
import { formatDue } from '../format'
import { useCreateFlashcard, useDeleteFlashcard, useEnroll, useFlashcard, useUpdateFlashcard } from '../hooks/useRevision'
import { flashcardSchema, type FlashcardInput, type FlashcardPayload } from '../schemas'
import type { Flashcard } from '../types'

function Breadcrumb({ current }: { current: string }) {
  return (
    <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
      <Link to="/flashcards" className="hover:text-indigo-600">
        Flashcards
      </Link>
      <span className="mx-1">/</span>
      <span>{current}</span>
    </nav>
  )
}

/** Whether the card is in the user's revision, with "Add to revision" when it isn't (e.g. a built-in card). */
function RevisionStatus({ card }: { card: Flashcard }) {
  const enroll = useEnroll()
  if (card.schedule) {
    return (
      <p className="flex flex-wrap items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
        In revision <StateBadge state={card.schedule.state} />
        {card.schedule.is_suspended ? <Badge tone="amber">Suspended</Badge> : <span>· due {formatDue(card.schedule.due_at)}</span>}
      </p>
    )
  }
  return (
    <div className="flex flex-wrap items-center gap-3 text-sm">
      <span className="text-slate-600 dark:text-slate-300">Not in your revision.</span>
      <Button variant="secondary" loading={enroll.isPending} onClick={() => enroll.mutate({ flashcard_ids: [card.id] })}>
        Add to revision
      </Button>
      {enroll.isError && <span className="text-red-600 dark:text-red-400">{toApiError(enroll.error).message}</span>}
    </div>
  )
}

const toInput = (card?: Flashcard, topicId?: number | null): FlashcardInput => ({
  front: card?.front ?? '',
  back: card?.back ?? '',
  hint: card?.hint ?? '',
  topic_id: card?.topic_id ?? topicId ?? null,
})

function FlashcardForm({ card, initialTopic = null }: { card?: Flashcard; initialTopic?: PickedTopic | null }) {
  const navigate = useNavigate()
  const create = useCreateFlashcard()
  const update = useUpdateFlashcard()
  const remove = useDeleteFlashcard()
  const [topic, setTopic] = useState<PickedTopic | null>(card?.topic ?? initialTopic)
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState(false)
  const [deleting, setDeleting] = useState(false)

  const form = useForm<FlashcardInput, unknown, FlashcardPayload>({
    resolver: zodResolver(flashcardSchema),
    defaultValues: toInput(card, initialTopic?.id),
  })
  const { errors, isDirty } = form.formState

  const onSubmit = form.handleSubmit((values) => {
    setError(null)
    const onError = (e: unknown) => setError(applyServerErrors(e, form.setError))
    if (card) {
      update.mutate(
        { id: card.id, input: values },
        {
          onSuccess: (result) => {
            form.reset(toInput(result))
            setSaved(true)
          },
          onError,
        },
      )
    } else {
      create.mutate(values, { onSuccess: (created) => navigate(`/flashcards/${created.id}`, { replace: true }), onError })
    }
  })

  return (
    <form noValidate className="space-y-6" onSubmit={onSubmit} onChange={() => setSaved(false)}>
      <header className="flex flex-wrap items-center justify-between gap-3">
        <Breadcrumb current={card ? 'Edit flashcard' : 'New flashcard'} />
        <div className="flex items-center gap-2">
          <span className="text-xs text-slate-500" role="status">
            {isDirty ? 'Unsaved changes' : saved ? 'Saved' : ''}
          </span>
          {card && (
            <Button variant="ghost" onClick={() => setDeleting(true)}>
              Delete
            </Button>
          )}
          <Button type="submit" loading={create.isPending || update.isPending} disabled={!!card && !isDirty}>
            {card ? 'Save' : 'Create flashcard'}
          </Button>
        </div>
      </header>

      {error && <Alert>{error}</Alert>}
      {card && <RevisionStatus card={card} />}

      <TopicPicker
        value={topic}
        error={errors.topic_id?.message}
        onChange={(t) => {
          setTopic(t)
          form.setValue('topic_id', t?.id ?? null, { shouldDirty: true })
          setSaved(false)
        }}
      />

      <Controller
        control={form.control}
        name="front"
        render={({ field, fieldState }) => <MarkdownEditor label="Front" compact value={field.value} onChange={field.onChange} error={fieldState.error?.message} />}
      />
      <Controller
        control={form.control}
        name="back"
        render={({ field, fieldState }) => <MarkdownEditor label="Back" compact value={field.value} onChange={field.onChange} error={fieldState.error?.message} />}
      />
      <TextField label="Hint (optional)" hint="A nudge shown on request before the answer." maxLength={255} error={errors.hint?.message} {...form.register('hint')} />

      {card && (
        <ConfirmDialog
          open={deleting}
          title="Delete flashcard?"
          message="The card and its place in your revision will be removed."
          loading={remove.isPending}
          onClose={() => setDeleting(false)}
          onConfirm={() => remove.mutate(card.id, { onSuccess: () => navigate('/flashcards', { replace: true }) })}
        />
      )}
    </form>
  )
}

function Skeleton() {
  return (
    <div className="space-y-4" aria-busy="true">
      <div className="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
      <div className="h-80 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
    </div>
  )
}

function ExistingFlashcard({ id }: { id: number }) {
  const { data: card, isPending, isError, error, refetch } = useFlashcard(id)
  if (isPending) return <Skeleton />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (card.can_edit) return <FlashcardForm key={card.id} card={card} />

  return (
    <div className="space-y-6">
      <Breadcrumb current="Flashcard" />
      <div className="flex flex-wrap items-center gap-2">
        {card.is_system && <Badge>Built-in · read-only</Badge>}
        {card.topic && (
          <Link to={`/topics/${card.topic.id}?tab=flashcards`} className="text-sm text-slate-500 hover:text-indigo-600">
            ▤ {card.topic.title}
          </Link>
        )}
      </div>
      <RevisionStatus card={card} />
      <section className="space-y-4 rounded-xl bg-white p-5 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
        <h2 className="text-sm font-semibold text-slate-500 dark:text-slate-400">Front</h2>
        <Markdown>{card.front}</Markdown>
        {card.hint && <p className="text-sm text-slate-500">Hint: {card.hint}</p>}
        <h2 className="border-t border-slate-200 pt-4 text-sm font-semibold text-slate-500 dark:border-slate-800 dark:text-slate-400">Back</h2>
        <Markdown>{card.back}</Markdown>
      </section>
    </div>
  )
}

function NewFlashcardForTopic({ topicId }: { topicId: number }) {
  const { data: topic, isPending, isError, error, refetch } = useTopic(topicId)
  if (isPending) return <Skeleton />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  return <FlashcardForm initialTopic={{ id: topic.id, title: topic.title }} />
}

/** /flashcards/new (optionally ?topic_id=) and /flashcards/:flashcardId. Built-in cards are shown read-only. */
export default function FlashcardEditorPage() {
  const { flashcardId } = useParams()
  const [params] = useSearchParams()
  const topicId = Number(params.get('topic_id'))

  if (flashcardId) return <ExistingFlashcard id={Number(flashcardId)} />
  if (topicId) return <NewFlashcardForTopic topicId={topicId} />
  return <FlashcardForm />
}
