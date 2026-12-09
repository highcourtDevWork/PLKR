import { useState } from 'react'
import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { useAttempts } from '../hooks/useQuizzes'
import type { QuizAttempt } from '../types'

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })

function Status({ attempt }: { attempt: QuizAttempt }) {
  if (attempt.status === 'in_progress') return <Badge tone="indigo">In progress</Badge>
  if (attempt.status === 'submitted') return <Badge tone="amber">Needs your grading</Badge>
  return <Badge tone={(attempt.percentage ?? 0) >= 70 ? 'emerald' : 'slate'}>{attempt.percentage ?? 0}%</Badge>
}

/** Every attempt, newest first. */
export default function QuizHistoryPage() {
  const [page, setPage] = useState(1)
  const { data, isPending, isError, error, refetch, isPlaceholderData } = useAttempts(page)

  return (
    <div className="space-y-6">
      <header>
        <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
          <Link to="/quizzes" className="hover:text-indigo-600">
            Quizzes
          </Link>
        </nav>
        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Attempt history</h1>
      </header>

      {isPending ? (
        <div className="h-40 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        <EmptyState title="No attempts yet" description="Your quiz results will show up here." />
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <ul className="divide-y divide-slate-200 rounded-xl bg-white border-[1.5px] border-slate-300 dark:divide-slate-800 dark:bg-slate-900 dark:border-slate-800">
            {data.data.map((a) => (
              <li key={a.id}>
                <Link to={`/quizzes/attempts/${a.id}`} className="flex flex-wrap items-center gap-3 p-4 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                  <div className="min-w-0 flex-1">
                    <p className="font-medium">{a.title}</p>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                      {a.scope.title ?? 'Deleted scope'} · {a.question_count} questions · {dateFormat.format(new Date(a.started_at))}
                      {a.timed_out && ' · time ran out'}
                    </p>
                  </div>
                  <Status attempt={a} />
                </Link>
              </li>
            ))}
          </ul>
          {data.meta.last_page > 1 && (
            <nav className="flex items-center justify-between text-sm" aria-label="Pagination">
              <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                ← Newer
              </Button>
              <span className="text-slate-500">
                Page {data.meta.current_page} of {data.meta.last_page}
              </span>
              <Button variant="secondary" disabled={page >= data.meta.last_page} onClick={() => setPage(page + 1)}>
                Older →
              </Button>
            </nav>
          )}
        </div>
      )}
    </div>
  )
}
