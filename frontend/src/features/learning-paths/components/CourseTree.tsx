import { useState } from 'react'
import { Link } from 'react-router'
import { moduleLessons } from '../lessons'
import type { LearningPathTree, TopicStatus } from '../types'

// Folder colours cycle through the modules.
const folderColors = ['text-amber-400', 'text-emerald-500', 'text-violet-400', 'text-orange-400', 'text-sky-500', 'text-teal-500', 'text-rose-400', 'text-lime-600', 'text-slate-500']

function StatusIcon({ status }: { status: TopicStatus }) {
  if (status === 'completed') {
    return (
      <span className="grid size-4 shrink-0 place-items-center rounded-full border-[1.5px] border-emerald-600 text-[9px] text-emerald-700 dark:text-emerald-400" role="img" aria-label="Completed">
        ✓
      </span>
    )
  }
  if (status === 'in_progress') {
    return <span className="size-4 shrink-0 rounded-full border-[1.5px] border-amber-500 bg-[linear-gradient(90deg,var(--color-amber-400)_50%,transparent_50%)]" role="img" aria-label="In progress" />
  }
  return <span className="h-4 w-3.5 shrink-0 rounded-[3px] border-[1.5px] border-slate-400 dark:border-slate-600" role="img" aria-label="Not started" />
}

interface CourseTreeProps {
  path: LearningPathTree
  activeTopicId?: number
}

/** The path as a folder tree: modules open and close, topics link to their page. */
export function CourseTree({ path, activeTopicId }: CourseTreeProps) {
  const activeModule = path.modules.find((m) => moduleLessons(m).some((t) => t.id === activeTopicId))
  const [open, setOpen] = useState<Set<number>>(() => new Set(activeModule ? [activeModule.id] : path.modules.slice(0, 1).map((m) => m.id)))
  const toggle = (id: number) =>
    setOpen((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  const lessons = path.modules.reduce((n, m) => n + moduleLessons(m).length, 0)

  return (
    <nav aria-label="Course outline" className="text-sm">
      <div className="mb-3 flex items-center gap-2 px-1">
        <span aria-hidden="true">▰</span>
        <Link to={`/paths/${path.id}`} className="flex-1 truncate font-bold hover:underline">
          {path.title}
        </Link>
        <span className="shrink-0 text-xs text-slate-500">{lessons} lessons</span>
      </div>
      <ol className="space-y-0.5">
        {path.modules.map((module, i) => {
          const items = moduleLessons(module)
          const done = items.filter((t) => t.progress.status === 'completed').length
          const isOpen = open.has(module.id)
          return (
            <li key={module.id}>
              <button
                type="button"
                onClick={() => toggle(module.id)}
                aria-expanded={isOpen}
                className="flex w-full items-center gap-2 rounded-lg px-1 py-1.5 text-left hover:bg-slate-100 dark:hover:bg-slate-800"
              >
                <span className="w-3 shrink-0 text-xs text-slate-500" aria-hidden="true">
                  {isOpen ? '▾' : '▸'}
                </span>
                <span className={`shrink-0 ${folderColors[i % folderColors.length]}`} aria-hidden="true">
                  ■
                </span>
                <span className={`flex-1 truncate ${isOpen ? 'font-bold' : 'font-semibold'}`}>
                  {String(i + 1).padStart(2, '0')}. {module.title}
                </span>
                <span className="shrink-0 text-xs text-slate-500">
                  {done}/{items.length}
                </span>
              </button>
              {isOpen && (
                <ul className="mt-0.5 mb-1 ml-3 space-y-0.5 border-l-[1.5px] border-slate-300 pl-2 dark:border-slate-700">
                  {items.length === 0 && <li className="px-2 py-1 text-xs text-slate-400">No topics yet.</li>}
                  {items.map((topic) => {
                    const active = topic.id === activeTopicId
                    return (
                      <li key={topic.id}>
                        <Link
                          to={`/topics/${topic.id}`}
                          aria-current={active ? 'page' : undefined}
                          className={`flex items-center gap-2 rounded-lg border-2 px-2 py-1 ${topic.parent_id ? 'ml-4' : ''} ${
                            active
                              ? 'border-slate-900 bg-indigo-200 font-semibold text-slate-900 shadow-hard-sm dark:border-black'
                              : 'border-transparent hover:bg-slate-100 dark:hover:bg-slate-800'
                          }`}
                        >
                          <StatusIcon status={topic.progress.status} />
                          <span className="min-w-0 flex-1 truncate">{topic.title}</span>
                        </Link>
                      </li>
                    )
                  })}
                </ul>
              )}
            </li>
          )
        })}
      </ol>
    </nav>
  )
}
