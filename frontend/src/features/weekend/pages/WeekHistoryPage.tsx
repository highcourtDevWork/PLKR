import { useState } from 'react'
import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { formatWeek } from '../format'
import { usePlans } from '../hooks/useWeekend'
import type { WeeklyPlan } from '../types'

function Score({ plan, previous }: { plan: WeeklyPlan; previous?: WeeklyPlan }) {
  const score = plan.report?.assessment?.score_percent ?? null
  if (score === null) return <span className="text-sm text-slate-400">No assessment</span>
  const before = previous?.report?.assessment?.score_percent ?? null
  const delta = before === null ? null : score - before
  return (
    <span className="flex items-center gap-2">
      <Badge tone={score >= 70 ? 'emerald' : score >= 50 ? 'amber' : 'rose'}>{score}%</Badge>
      {delta !== null && delta !== 0 && (
        <span className={`text-xs font-semibold ${delta > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400'}`}>
          {delta > 0 ? '▲' : '▼'} {Math.abs(delta)}
        </span>
      )}
    </span>
  )
}

/** Every planned week, newest first, with its score and the change from the week before. */
export default function WeekHistoryPage() {
  const [page, setPage] = useState(1)
  const { data, isPending, isError, error, refetch, isPlaceholderData } = usePlans(page)

  return (
    <div className="space-y-6">
      <header>
        <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
          <Link to="/weekend" className="hover:text-indigo-600">
            Weekend
          </Link>
        </nav>
        <h1 className="mt-1 text-3xl font-extrabold tracking-tight">Past weeks</h1>
      </header>

      {isPending ? (
        <div className="h-40 animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        <EmptyState title="No weeks yet" description="Plan your first weekend to start tracking your progress." action={<Link to="/weekend" className="font-semibold underline">Plan this weekend</Link>} />
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <ul className="divide-y divide-slate-200 rounded-2xl border-[1.5px] border-slate-300 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            {data.data.map((plan, i) => (
              <li key={plan.id} className="flex flex-wrap items-center gap-4 p-4">
                <div className="min-w-0 flex-1">
                  <Link to={`/weekend/${plan.id}`} className="font-bold hover:underline">
                    Week of {formatWeek(plan.week_start, plan.week_end)}
                  </Link>
                  <p className="truncate text-xs text-slate-500">{plan.learning_paths.map((p) => p.title).join(' · ')}</p>
                </div>
                <span className="text-sm text-slate-600 dark:text-slate-300">
                  {plan.report ? `${plan.report.topics_completed} / ${plan.report.topics_planned} topics` : `${plan.topic_count ?? 0} topics planned`}
                </span>
                <Score plan={plan} previous={data.data[i + 1]} />
                {plan.status === 'completed' ? <Badge tone="emerald">Finished</Badge> : <Badge tone="indigo">In progress</Badge>}
              </li>
            ))}
          </ul>
          {data.meta.last_page > 1 && (
            <div className="flex items-center gap-3">
              <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                Newer
              </Button>
              <span className="text-sm text-slate-500">
                Page {data.meta.current_page} of {data.meta.last_page}
              </span>
              <Button variant="secondary" disabled={page >= data.meta.last_page} onClick={() => setPage((p) => p + 1)}>
                Older
              </Button>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
