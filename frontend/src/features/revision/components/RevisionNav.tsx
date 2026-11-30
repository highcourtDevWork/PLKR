import { Link, NavLink } from 'react-router'
import { useRevisionSummary } from '../hooks/useRevision'

const tabClass = ({ isActive }: { isActive: boolean }) =>
  `border-b-2 pb-3 text-sm font-medium whitespace-nowrap ${
    isActive ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-slate-100'
  }`

/** Header shared by the schedules and flashcards pages: title, "Start review" and the two tabs. */
export function RevisionNav({ description }: { description: string }) {
  const { data: summary } = useRevisionSummary()
  const available = summary ? summary.due_now + summary.new_available : 0

  return (
    <div className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">Revision</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">{description}</p>
        </div>
        <Link
          to="/review"
          className="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
        >
          Start review{available > 0 && <span className="rounded-full bg-white/20 px-2 text-xs">{available}</span>}
        </Link>
      </header>
      <nav className="border-b border-slate-200 dark:border-slate-800" aria-label="Revision sections">
        <div className="-mb-px flex gap-6">
          <NavLink to="/review/schedules" className={tabClass}>
            Scheduled items
          </NavLink>
          <NavLink to="/flashcards" end className={tabClass}>
            Flashcards
          </NavLink>
        </div>
      </nav>
    </div>
  )
}
