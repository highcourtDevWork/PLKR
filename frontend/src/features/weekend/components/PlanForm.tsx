import { useState } from 'react'
import { Button } from '@/components/ui/Button'
import { ProgressBar } from '@/components/ui/Badge'
import { Alert, EmptyState, ErrorState } from '@/components/ui/states'
import { usePaths } from '@/features/learning-paths/hooks/useLearningPaths'
import { toApiError } from '@/lib/errors'
import { formatDay, formatMinutes, weekdayLabel } from '../format'
import { useCreatePlan } from '../hooks/useWeekend'
import type { CurrentWeek } from '../types'

export const MAX_FOCUS_PATHS = 3

/** Choose 1–3 focus paths; the server fills the study time with their next topics. */
export function PlanForm({ week }: { week: CurrentWeek['meta'] }) {
  const { data: paths, isPending, isError, error, refetch } = usePaths()
  const create = useCreatePlan()
  const [selected, setSelected] = useState<number[]>([])

  const toggle = (id: number) =>
    setSelected((list) => (list.includes(id) ? list.filter((x) => x !== id) : list.length < MAX_FOCUS_PATHS ? [...list, id] : list))

  const apiError = create.isError ? toApiError(create.error) : null
  const message = apiError ? (Object.values(apiError.errors)[0]?.[0] ?? apiError.message) : null
  const learnDays = week.learn_days.map((d) => weekdayLabel(d.weekday)).join(' and ')

  return (
    <section className="space-y-5">
      <div className="rounded-xl border-[1.5px] border-violet-300 bg-violet-100 p-4 text-sm text-slate-900 dark:border-violet-400 dark:bg-violet-200">
        <p className="font-semibold">How it works</p>
        <ul className="mt-2 list-inside list-disc space-y-1">
          <li>
            <strong>{learnDays}</strong> ({week.learn_days.map((d) => formatDay(d.date)).join(', ')}): learn the next topics of your focus paths, about{' '}
            {formatMinutes(week.study_minutes_per_day)} a day.
          </li>
          <li>
            <strong>{weekdayLabel(week.practice_day.weekday)}</strong> ({formatDay(week.practice_day.date)}): revise weak topics, clear your reviews and
            take the 20-question weekly assessment (30 minutes).
          </li>
          <li>Finish the week to get your report and recommendations for next weekend.</li>
        </ul>
      </div>

      <div>
        <h2 className="font-bold">Choose up to {MAX_FOCUS_PATHS} focus paths for this week</h2>
        <p className="text-sm text-slate-500 dark:text-slate-400">Study days and time per day are in Settings.</p>
      </div>

      {isPending ? (
        <div className="h-40 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : paths.length === 0 ? (
        <EmptyState title="No learning paths yet" description="Create a learning path first, then plan your weekend from it." />
      ) : (
        <fieldset className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          <legend className="sr-only">Focus paths</legend>
          {paths.map((path) => {
            const checked = selected.includes(path.id)
            const total = path.topics_count ?? 0
            const done = path.completed_topics_count ?? 0
            return (
              <label
                key={path.id}
                className={`flex cursor-pointer flex-col gap-2 rounded-xl border-2 p-4 transition ${
                  checked
                    ? 'border-slate-900 bg-indigo-100 shadow-hard-sm dark:border-black dark:bg-indigo-200 dark:text-slate-900'
                    : 'border-slate-300 bg-white hover:border-slate-900 dark:border-slate-800 dark:bg-slate-900'
                } ${!checked && selected.length >= MAX_FOCUS_PATHS ? 'opacity-50' : ''}`}
              >
                <span className="flex items-start gap-2">
                  <input
                    type="checkbox"
                    className="mt-1"
                    aria-label={path.title}
                    checked={checked}
                    disabled={!checked && selected.length >= MAX_FOCUS_PATHS}
                    onChange={() => toggle(path.id)}
                  />
                  <span className="font-semibold">{path.title}</span>
                </span>
                <ProgressBar value={total ? (done / total) * 100 : 0} label={`${path.title} progress`} />
                <span className="text-xs text-slate-500">
                  {done} of {total} topics completed
                </span>
              </label>
            )
          })}
        </fieldset>
      )}

      {message && <Alert>{message}</Alert>}

      <Button onClick={() => create.mutate(selected)} disabled={selected.length === 0} loading={create.isPending}>
        Plan this weekend
      </Button>
    </section>
  )
}
