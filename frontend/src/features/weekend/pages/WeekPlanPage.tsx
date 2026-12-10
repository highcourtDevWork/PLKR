import { Link, useParams } from 'react-router'
import { ErrorState } from '@/components/ui/states'
import { PlanView } from '../components/PlanView'
import { usePlan } from '../hooks/useWeekend'

/** One week from the history. */
export default function WeekPlanPage() {
  const planId = Number(useParams().planId)
  const { data: plan, isPending, isError, error, refetch } = usePlan(planId)

  return (
    <div className="space-y-6">
      <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <Link to="/weekend" className="hover:text-indigo-600">
          Weekend
        </Link>{' '}
        /{' '}
        <Link to="/weekend/history" className="hover:text-indigo-600">
          Past weeks
        </Link>
      </nav>
      {isPending ? (
        <div className="h-64 animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : (
        <PlanView plan={plan} />
      )}
    </div>
  )
}
