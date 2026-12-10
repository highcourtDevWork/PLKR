import { Link } from 'react-router'
import { ErrorState } from '@/components/ui/states'
import { PlanForm } from '../components/PlanForm'
import { PlanView } from '../components/PlanView'
import { formatWeek } from '../format'
import { useCurrentWeek } from '../hooks/useWeekend'

/** This week: the plan form until the week is planned, then the plan. */
export default function WeekendPage() {
  const { data, isPending, isError, error, refetch } = useCurrentWeek()

  if (isPending) {
    return (
      <div className="space-y-4" aria-busy="true">
        <div className="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
        <div className="h-64 animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800" />
      </div>
    )
  }
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  return (
    <div className="space-y-6">
      <nav className="flex justify-end text-sm" aria-label="Weekend sections">
        <Link to="/weekend/history" className="font-semibold underline decoration-indigo-400 decoration-2 underline-offset-2">
          Past weeks →
        </Link>
      </nav>
      {data.data ? (
        <PlanView plan={data.data} />
      ) : (
        <>
          <header className="space-y-1">
            <p className="text-xs font-bold tracking-widest text-slate-500 uppercase">Weekend sprint</p>
            <h1 className="text-3xl font-extrabold tracking-tight">Plan the week of {formatWeek(data.meta.week_start, data.meta.week_end)}</h1>
          </header>
          <PlanForm week={data.meta} />
        </>
      )}
    </div>
  )
}
