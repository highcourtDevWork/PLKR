import { Link } from 'react-router'
import { Badge, type BadgeTone } from '@/components/ui/Badge'
import { Spinner } from '@/components/ui/Spinner'
import { useGeneration } from '../hooks/useAi'
import { GENERATION_KINDS, type AiGeneration } from '../types'

const STATUS: Record<AiGeneration['status'], { label: string; tone: BadgeTone }> = {
  queued: { label: 'Queued', tone: 'slate' },
  running: { label: 'Generating', tone: 'indigo' },
  succeeded: { label: 'Done', tone: 'emerald' },
  failed: { label: 'Failed', tone: 'rose' },
}

const linkClass = 'font-medium text-indigo-600 hover:underline dark:text-indigo-400'

function Result({ generation }: { generation: AiGeneration }) {
  const out = generation.output
  if (!out) return null
  const topicId = generation.topic_id
  switch (generation.kind) {
    case 'questions': {
      const n = out.question_ids?.length ?? 0
      return (
        <Link to={`/questions/review?generation=${generation.id}`} className={linkClass}>
          Review {n} {n === 1 ? 'question' : 'questions'} →
        </Link>
      )
    }
    case 'flashcards': {
      const n = out.flashcard_ids?.length ?? 0
      return (
        <span className="flex flex-wrap gap-4">
          <span>
            {n} {n === 1 ? 'flashcard was' : 'flashcards were'} added to your revision.
          </span>
          {topicId && (
            <>
              <Link to={`/topics/${topicId}?tab=flashcards`} className={linkClass}>
                See the flashcards
              </Link>
              <Link to={`/review?topic_id=${topicId}`} className={linkClass}>
                Review them now →
              </Link>
            </>
          )}
        </span>
      )
    }
    case 'notes':
    case 'examples':
      return out.note_id ? (
        <Link to={`/notes/${out.note_id}`} className={linkClass}>
          Open the note →
        </Link>
      ) : null
    default:
      return null
  }
}

/** Progress of one generation, polled until it finishes, with a link to what it created. */
export function GenerationStatus({ id, onDismiss }: { id: number; onDismiss?: () => void }) {
  const { data: generation, isError, error } = useGeneration(id)
  const kind = generation && GENERATION_KINDS.find((k) => k.value === generation.kind)?.label
  const status = generation && STATUS[generation.status]
  const active = generation && (generation.status === 'queued' || generation.status === 'running')

  return (
    <div className="flex items-start gap-3 rounded-xl bg-white p-4 text-sm border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800" aria-live="polite">
      <span className="mt-0.5 text-indigo-600 dark:text-indigo-400" aria-hidden="true">
        {active ? <Spinner className="size-4" /> : '✦'}
      </span>
      <div className="min-w-0 flex-1 space-y-1">
        {isError ? (
          <p className="text-red-700 dark:text-red-300">Could not load the generation: {error.message}</p>
        ) : !generation ? (
          <p className="text-slate-500">Loading…</p>
        ) : (
          <>
            <p className="flex flex-wrap items-center gap-2">
              <span className="font-medium">
                {kind ?? generation.kind}
                {generation.topic && ` · ${generation.topic.title}`}
              </span>
              {status && <Badge tone={status.tone}>{status.label}</Badge>}
            </p>
            {active && <p className="text-slate-500 dark:text-slate-400">This runs in the background and can take a minute.</p>}
            {generation.status === 'failed' && (
              <p className="text-red-700 dark:text-red-300">
                {generation.error ?? 'The generation failed.'} Nothing was created.
              </p>
            )}
            {generation.status === 'succeeded' && <Result generation={generation} />}
          </>
        )}
      </div>
      {onDismiss && !active && (
        <button type="button" onClick={onDismiss} className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" aria-label="Dismiss">
          ✕
        </button>
      )}
    </div>
  )
}
