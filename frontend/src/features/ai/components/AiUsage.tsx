import { Badge, ProgressBar } from '@/components/ui/Badge'
import { ErrorState } from '@/components/ui/states'
import { useAiUsage } from '../hooks/useAi'
import { AI_SETUP_HINT } from './AiGate'

const number = new Intl.NumberFormat()
const time = new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit' })

/** Settings: whether AI is on, the model, and today's tokens against the daily budget. */
export function AiUsage() {
  const { data: usage, isPending, isError, error, refetch } = useAiUsage()

  if (isPending) return <div className="h-16 animate-pulse rounded-md bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  const used = usage.daily_budget > 0 ? (usage.tokens_today / usage.daily_budget) * 100 : 0

  return (
    <dl className="grid gap-4 text-sm sm:grid-cols-2">
      <div>
        <dt className="text-slate-500 dark:text-slate-400">Status</dt>
        <dd className="mt-1">
          {usage.configured ? <Badge tone="emerald">On</Badge> : <Badge tone="amber">Off</Badge>}
          {!usage.configured && <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{AI_SETUP_HINT}</p>}
        </dd>
      </div>
      <div>
        <dt className="text-slate-500 dark:text-slate-400">Model</dt>
        <dd className="mt-1 font-mono text-xs">
          {usage.provider} · {usage.model}
        </dd>
      </div>
      <div className="sm:col-span-2">
        <dt className="text-slate-500 dark:text-slate-400">Tokens today</dt>
        <dd className="mt-1 space-y-1.5">
          <p>
            <span className="font-medium tabular-nums">{number.format(usage.tokens_today)}</span> of {number.format(usage.daily_budget)} ·{' '}
            {number.format(usage.remaining)} left · resets at {time.format(new Date(usage.resets_at))}
          </p>
          <ProgressBar value={used} label="Daily AI budget used" />
        </dd>
      </div>
    </dl>
  )
}
