import { useState } from 'react'
import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, EmptyState, ErrorState } from '@/components/ui/states'
import { toApiError } from '@/lib/errors'
import { plainExcerpt } from '@/features/notes/excerpt'
import { ItemTypeBadge, RiskBadge, StateBadge } from '../components/badges'
import { Forecast } from '../components/Forecast'
import { RevisionNav } from '../components/RevisionNav'
import { formatDue } from '../format'
import { useDeleteSchedule, useSchedules, useUpdateSchedule } from '../hooks/useRevision'
import { RISKS, STATES, type Schedule, type ScheduleFilters } from '../types'

const selectClass = 'rounded-md border-0 bg-white py-2 text-sm ring-1 ring-slate-300 ring-inset dark:bg-slate-900 dark:ring-slate-700'
const actionClass = 'rounded px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 disabled:opacity-50 dark:text-slate-300 dark:hover:bg-slate-800'

type Pending = { kind: 'reset' | 'remove'; schedule: Schedule } | null

function itemLink(s: Schedule) {
  return s.item_type === 'flashcard' ? `/flashcards/${s.flashcard_id}` : `/questions/${s.question_id}`
}

/** /review/schedules: everything in the user's revision, with risk, suspend, reset and remove, plus the forecast. */
export default function SchedulesPage() {
  const [filters, setFilters] = useState<ScheduleFilters>({})
  const { data, isPending, isError, error, refetch, isPlaceholderData, dataUpdatedAt } = useSchedules(filters)
  const update = useUpdateSchedule()
  const remove = useDeleteSchedule()
  const [pending, setPending] = useState<Pending>(null)
  const [actionError, setActionError] = useState<string | null>(null)

  const set = (changes: Partial<ScheduleFilters>) => setFilters((f) => ({ ...f, ...changes, page: 'page' in changes ? changes.page : undefined }))
  const filtered = Object.entries(filters).some(([k, v]) => k !== 'page' && k !== 'sort' && v !== undefined)
  const onError = (e: unknown) => setActionError(toApiError(e).message)

  const select = <K extends keyof ScheduleFilters>(label: string, key: K, options: { value: string; label: string }[], all: string) => (
    <select
      aria-label={label}
      value={(filters[key] as string | undefined) ?? ''}
      onChange={(e) => set({ [key]: e.target.value || undefined } as Partial<ScheduleFilters>)}
      className={selectClass}
    >
      <option value="">{all}</option>
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  )

  const confirm = () => {
    if (!pending) return
    const done = {
      onSuccess: () => setPending(null),
      onError: (e: unknown) => {
        setPending(null)
        onError(e)
      },
    }
    if (pending.kind === 'reset') update.mutate({ id: pending.schedule.id, input: { reset: true } }, done)
    else remove.mutate(pending.schedule.id, done)
  }

  const meta = data?.meta
  // Due dates are shown relative to when the list was fetched.
  const now = dataUpdatedAt

  return (
    <div className="space-y-6">
      <RevisionNav description="Everything you are memorising, when it is due next and how likely you are to forget it." />

      <Forecast />

      <div className="flex flex-wrap gap-3">
        {select('State', 'state', STATES, 'All states')}
        {select('Forgetting risk', 'risk', RISKS, 'Any risk')}
        {select('Item type', 'type', [{ value: 'flashcard', label: 'Flashcards' }, { value: 'question', label: 'Questions' }], 'Cards and questions')}
        {select('Suspended', 'is_suspended', [{ value: 'false', label: 'Active' }, { value: 'true', label: 'Suspended' }], 'Active and suspended')}
        {select('Sort', 'sort', [{ value: '-last_reviewed_at', label: 'Recently reviewed' }], 'Due first')}
      </div>

      {actionError && <Alert>{actionError}</Alert>}

      {isPending ? (
        <div className="space-y-2" aria-busy="true">
          {[0, 1, 2].map((i) => (
            <div key={i} className="h-16 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        filtered ? (
          <EmptyState title="No matching items" description="Try other filters." />
        ) : (
          <EmptyState
            title="Nothing in revision yet"
            description="Create flashcards, or add questions to revision from the question bank or a quiz's results."
            action={
              <Link to="/flashcards/new" className="text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400">
                Create a flashcard
              </Link>
            }
          />
        )
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <ul className="divide-y divide-slate-200 rounded-xl bg-white border-[1.5px] border-slate-300 dark:divide-slate-800 dark:bg-slate-900 dark:border-slate-800">
            {data.data.map((s) => (
              <li key={s.id} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                  <Link to={itemLink(s)} className="line-clamp-2 text-sm font-medium hover:text-indigo-600 dark:hover:text-indigo-400">
                    {s.item ? plainExcerpt(s.item.text) : `#${s.id}`}
                  </Link>
                  <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                    <ItemTypeBadge type={s.item_type} />
                    <StateBadge state={s.state} />
                    <RiskBadge risk={s.risk} />
                    {s.is_suspended && <Badge tone="amber">Suspended</Badge>}
                    {s.topic && <span>▤ {s.topic.title}</span>}
                    <span title={new Date(s.due_at).toLocaleString()}>Due {formatDue(s.due_at, now)}</span>
                    <span>
                      {s.reps} reps · {s.lapses} lapses
                    </span>
                  </div>
                </div>
                <div className="flex shrink-0 gap-1" role="group" aria-label="Actions">
                  <button
                    type="button"
                    className={actionClass}
                    disabled={update.isPending}
                    onClick={() => update.mutate({ id: s.id, input: { is_suspended: !s.is_suspended } }, { onSuccess: () => setActionError(null), onError })}
                  >
                    {s.is_suspended ? 'Unsuspend' : 'Suspend'}
                  </button>
                  <button type="button" className={actionClass} onClick={() => setPending({ kind: 'reset', schedule: s })}>
                    Reset
                  </button>
                  <button type="button" className={`${actionClass} text-red-600 dark:text-red-400`} onClick={() => setPending({ kind: 'remove', schedule: s })}>
                    Remove
                  </button>
                </div>
              </li>
            ))}
          </ul>
          {meta && meta.last_page > 1 && (
            <nav className="flex items-center justify-between text-sm" aria-label="Pagination">
              <Button variant="secondary" disabled={meta.current_page <= 1} onClick={() => set({ page: meta.current_page - 1 })}>
                ← Previous
              </Button>
              <span className="text-slate-500">
                Page {meta.current_page} of {meta.last_page} · {meta.total} items
              </span>
              <Button variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => set({ page: meta.current_page + 1 })}>
                Next →
              </Button>
            </nav>
          )}
        </div>
      )}

      <ConfirmDialog
        open={!!pending}
        title={pending?.kind === 'reset' ? 'Reset this item?' : 'Remove from revision?'}
        message={
          pending?.kind === 'reset'
            ? 'Its memory state starts over as a new item, due now. The review history is kept.'
            : 'It will no longer be scheduled and its review history is deleted. The card or question itself stays.'
        }
        confirmLabel={pending?.kind === 'reset' ? 'Reset' : 'Remove'}
        loading={update.isPending || remove.isPending}
        onClose={() => setPending(null)}
        onConfirm={confirm}
      />
    </div>
  )
}
