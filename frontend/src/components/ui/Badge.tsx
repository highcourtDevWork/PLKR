import type { ReactNode } from 'react'

// Pastel chips with an ink outline, readable in both themes.
const tones = {
  slate: 'bg-slate-100 dark:bg-slate-300',
  indigo: 'bg-indigo-100 dark:bg-indigo-200',
  emerald: 'bg-emerald-100 dark:bg-emerald-200',
  amber: 'bg-amber-100 dark:bg-amber-200',
  rose: 'bg-rose-100 dark:bg-rose-200',
  violet: 'bg-violet-100 dark:bg-violet-200',
}

export type BadgeTone = keyof typeof tones

export function Badge({ tone = 'slate', children }: { tone?: BadgeTone; children: ReactNode }) {
  return (
    <span className={`inline-flex items-center gap-1 rounded-full border-[1.5px] border-slate-900 px-2.5 py-0.5 text-xs font-semibold text-slate-900 ${tones[tone]}`}>
      {children}
    </span>
  )
}

export function ProgressBar({ value, label }: { value: number; label: string }) {
  const pct = Math.max(0, Math.min(100, Math.round(value)))
  return (
    <div className="h-2 w-full overflow-hidden rounded-full border border-slate-900 bg-white dark:border-black dark:bg-slate-800" role="progressbar" aria-label={label} aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
      <div className="h-full bg-indigo-400 transition-all" style={{ width: `${pct}%` }} />
    </div>
  )
}
