import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, EmptyState, ErrorState } from '@/components/ui/states'
import { toApiError } from '@/lib/errors'
import { QuestionDetail } from '../components/QuestionDetail'
import { useQuestions, useReviewQuestions } from '../hooks/useQuestions'
import type { Question } from '../types'

const reviewError = (error: unknown) => {
  const e = toApiError(error)
  return Object.values(e.errors)[0]?.[0] ?? e.message
}

/** One question waiting for review. The list is fetched with include=options, so the card has the answers. */
function ReviewCard({ item }: { item: Question }) {
  const review = useReviewQuestions()
  const decide = (approve: boolean) => review.mutate(approve ? { approve: [item.id], reject: [] } : { approve: [], reject: [item.id] })

  return (
    <li className="space-y-4 rounded-lg bg-slate-50 p-4 ring-1 ring-slate-200 dark:bg-slate-900/50 dark:ring-slate-800" aria-label={`Question ${item.id}`}>
      <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
        <Badge tone="amber">Awaiting review</Badge>
        {item.topic && <span>▤ {item.topic.title}</span>}
      </div>
      <QuestionDetail question={item} />
      {review.isError && <Alert>{reviewError(review.error)}</Alert>}
      <div className="flex flex-wrap gap-2">
        <Button onClick={() => decide(true)} loading={review.isPending && !!review.variables?.approve.length}>
          Approve
        </Button>
        <Button variant="secondary" onClick={() => decide(false)} loading={review.isPending && !!review.variables?.reject.length}>
          Reject
        </Button>
        <Link
          to={`/questions/${item.id}`}
          className="rounded-md px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
        >
          Edit
        </Link>
      </div>
    </li>
  )
}

/** /questions/review: AI-generated questions waiting for approval, optionally one generation's (?generation=). */
export default function QuestionReviewPage() {
  const [params, setParams] = useSearchParams()
  const generation = Number(params.get('generation')) || undefined
  const { data, isPending, isError, error, refetch, isPlaceholderData } = useQuestions({ status: 'pending_review', ai_generation_id: generation, include: 'options' })
  const bulk = useReviewQuestions()
  const [rejectingAll, setRejectingAll] = useState(false)
  const ids = data?.data.map((q) => q.id) ?? []
  const more = data ? data.meta.total > data.data.length : false

  return (
    <div className="space-y-6">
      <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <Link to="/questions" className="hover:text-indigo-600">
          Questions
        </Link>
        <span className="mx-1">/</span>
        <span>Review</span>
      </nav>
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">Review AI questions</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
            Check each generated question. Approved ones join your bank and quizzes; rejected ones are hidden.
          </p>
          {generation && (
            <p className="mt-2 text-sm">
              Showing one generation.{' '}
              <button type="button" className="text-indigo-600 hover:underline dark:text-indigo-400" onClick={() => setParams({}, { replace: true })}>
                Show all awaiting review
              </button>
            </p>
          )}
        </div>
        {ids.length > 0 && (
          <div className="flex flex-wrap gap-2">
            <Button onClick={() => bulk.mutate({ approve: ids, reject: [] })} loading={bulk.isPending && !!bulk.variables?.approve.length}>
              {more ? `Approve these ${ids.length}` : 'Approve all'}
            </Button>
            <Button variant="secondary" onClick={() => setRejectingAll(true)}>
              {more ? `Reject these ${ids.length}` : 'Reject all'}
            </Button>
          </div>
        )}
      </header>

      {bulk.isError && <Alert>{reviewError(bulk.error)}</Alert>}

      {isPending ? (
        <div className="space-y-3" aria-busy="true">
          {[0, 1].map((i) => (
            <div key={i} className="h-40 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        <EmptyState
          title="Nothing to review"
          description="Questions you generate with AI on a topic page wait here until you approve or reject them."
          action={
            <Link to="/questions" className="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">
              Back to the question bank
            </Link>
          }
        />
      ) : (
        <>
          <ol className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
            {data.data.map((q) => (
              <ReviewCard key={q.id} item={q} />
            ))}
          </ol>
          {more && (
            <p className="text-sm text-slate-500">
              Showing {data.data.length} of {data.meta.total}. The next ones appear when you have reviewed these.
            </p>
          )}
        </>
      )}

      <ConfirmDialog
        open={rejectingAll}
        title="Reject these questions?"
        message={`${ids.length === 1 ? 'This question' : `These ${ids.length} questions`} will be hidden from your bank and never used in quizzes.`}
        confirmLabel="Reject"
        loading={bulk.isPending}
        onClose={() => setRejectingAll(false)}
        onConfirm={() => bulk.mutate({ approve: [], reject: ids }, { onSuccess: () => setRejectingAll(false) })}
      />
    </div>
  )
}
