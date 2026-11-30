import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ProgressBar } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { ThemeToggle } from '@/components/layout/ThemeToggle'
import { ReviewItem } from '../components/ReviewItem'
import { formatWait } from '../format'
import { useReviewQueue } from '../hooks/useRevision'
import type { QueueScope, Rating } from '../types'

/** Refetch by itself when the next learning step is at most this far away. */
const AUTO_REFETCH_MAX_MS = 60 * 60 * 1000

/**
 * /review (optionally ?topic_id= or ?learning_path_id=): a full-focus session outside the app shell.
 * It works through one fetched batch, then refetches: learning steps that came due meanwhile join the next batch.
 */
export default function ReviewSessionPage() {
  const [params] = useSearchParams()
  const topicId = Number(params.get('topic_id')) || undefined
  const scope: QueueScope = topicId ? { topic_id: topicId } : { learning_path_id: Number(params.get('learning_path_id')) || undefined }
  const queue = useReviewQueue(scope)
  const { data, isPending, isError, error, refetch, isFetching, dataUpdatedAt } = queue

  // The position is tied to the batch it belongs to, so a refetched batch starts at its first item.
  const [position, setPosition] = useState({ batch: 0, index: 0 })
  const [reviewed, setReviewed] = useState({ total: 0, again: 0 })
  const index = position.batch === dataUpdatedAt ? position.index : 0
  const items = data?.data ?? []
  const batchDone = items.length > 0 && index >= items.length

  useEffect(() => {
    if (batchDone) void refetch()
  }, [batchDone, refetch])

  // Nothing left now, but a learning step is due soon: fetch again when it is.
  const wait = data?.meta.next_due_at ? Date.parse(data.meta.next_due_at) - Date.parse(data.meta.server_now) : null
  const empty = !!data && items.length === 0
  useEffect(() => {
    if (!empty || wait === null || wait > AUTO_REFETCH_MAX_MS) return
    const timer = setTimeout(() => void refetch(), Math.max(wait, 0) + 1000)
    return () => clearTimeout(timer)
  }, [empty, wait, refetch])

  const next = (rating: Rating | null) => {
    if (rating !== null) setReviewed((r) => ({ total: r.total + 1, again: r.again + (rating === 1 ? 1 : 0) }))
    setPosition({ batch: dataUpdatedAt, index: index + 1 })
  }

  const exitTo = topicId ? `/topics/${topicId}` : '/'
  const current = batchDone ? undefined : items[index]

  let body
  if (isPending) {
    body = (
      <div className="space-y-4" aria-busy="true">
        <div className="h-2 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
        <div className="h-72 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
      </div>
    )
  } else if (isError) {
    body = <ErrorState message={error.message} onRetry={() => void refetch()} />
  } else if (empty) {
    const soon = wait !== null && wait <= AUTO_REFETCH_MAX_MS
    body = (
      <EmptyState
        title={soon ? 'Nothing due right now' : 'All done for today'}
        description={[
          reviewed.total > 0 && `You reviewed ${reviewed.total} ${reviewed.total === 1 ? 'item' : 'items'} this session.`,
          wait !== null ? `Next card due in ${formatWait(wait / 1000)}.` : 'Nothing else is scheduled. Add flashcards or questions to revision.',
        ]
          .filter(Boolean)
          .join(' ')}
        action={
          <div className="flex flex-wrap justify-center gap-3">
            {soon && (
              <Button variant="secondary" loading={isFetching} onClick={() => void refetch()}>
                Check again
              </Button>
            )}
            <Link to="/review/schedules" className="rounded-md px-3.5 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950">
              Scheduled items
            </Link>
          </div>
        }
      />
    )
  } else if (!current) {
    body = (
      <p className="py-16 text-center text-sm text-slate-500" role="status">
        Loading the next cards…
      </p>
    )
  } else {
    body = <ReviewItem key={current.schedule.id} item={current} onNext={next} />
  }

  return (
    <div className="min-h-screen bg-slate-50 dark:bg-slate-950">
      <header className="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div className="mx-auto flex h-14 max-w-3xl items-center gap-4 px-4 sm:px-6">
          <Link to={exitTo} className="text-sm font-medium text-slate-600 hover:text-indigo-600 dark:text-slate-300">
            ✕ Exit
          </Link>
          <h1 className="text-sm font-semibold">Review{current?.topic && topicId ? ` · ${current.topic.title}` : ''}</h1>
          <div className="ml-auto flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
            {data && (
              <span title="Due now · new available">
                {data.meta.counts.due} due · {data.meta.counts.new} new
              </span>
            )}
            <span role="status" aria-label="Reviewed this session">
              {reviewed.total} reviewed
            </span>
            <ThemeToggle />
          </div>
        </div>
        {items.length > 0 && (
          <div className="mx-auto flex max-w-3xl items-center gap-3 px-4 pb-3 sm:px-6">
            <ProgressBar value={(Math.min(index, items.length) / items.length) * 100} label="Batch progress" />
            <span className="text-xs whitespace-nowrap text-slate-500 tabular-nums">
              {Math.min(index, items.length)} / {items.length}
            </span>
          </div>
        )}
      </header>
      <main className="mx-auto max-w-3xl px-4 py-8 sm:px-6">{body}</main>
    </div>
  )
}
