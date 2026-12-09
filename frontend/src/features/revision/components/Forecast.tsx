import { ErrorState } from '@/components/ui/states'
import { useForecast } from '../hooks/useRevision'

const dayLabel = (date: string) => {
  const [y, m, d] = date.split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' })
}

/** Due items per local day for the next 30 days (overdue counted on day 0), as a plain bar chart. */
export function Forecast() {
  const { data, isPending, isError, error, refetch } = useForecast()

  return (
    <section className="rounded-xl bg-white p-5 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800" aria-labelledby="forecast-title">
      <div className="flex items-baseline justify-between gap-4">
        <h2 id="forecast-title" className="font-semibold">
          Next 30 days
        </h2>
        {data && <span className="text-xs text-slate-500">{data.reduce((sum, d) => sum + d.due, 0)} reviews due</span>}
      </div>
      {isPending ? (
        <div className="mt-4 h-28 animate-pulse rounded bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <div className="mt-4">
          <ErrorState message={error.message} onRetry={() => void refetch()} />
        </div>
      ) : (
        <Bars days={data} />
      )}
    </section>
  )
}

function Bars({ days }: { days: { date: string; due: number }[] }) {
  const max = Math.max(1, ...days.map((d) => d.due))
  return (
    <>
      <ol className="mt-4 flex h-28 items-end gap-0.5" aria-label="Reviews due per day">
        {days.map((d, i) => {
          const label = `${i === 0 ? 'Today' : dayLabel(d.date)}: ${d.due} due`
          return (
            <li key={d.date} className="flex h-full flex-1 items-end" title={label} aria-label={label}>
              <div
                className={`w-full rounded-t-sm ${i === 0 ? 'bg-indigo-600' : 'bg-indigo-300 dark:bg-indigo-800'}`}
                style={{ height: d.due ? `${Math.max(4, (d.due / max) * 100)}%` : '1px' }}
              />
            </li>
          )
        })}
      </ol>
      <div className="mt-1 flex justify-between text-[11px] text-slate-500">
        <span>Today</span>
        {days.length > 0 && <span>{dayLabel(days[days.length - 1].date)}</span>}
      </div>
    </>
  )
}
