import { Link } from 'react-router'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { useConversations } from '../hooks/useAi'
import { purposeLabel } from '../types'

const dateFormat = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric' })

/** The user's conversations, most recently active first (the API sorts on updated_at). */
export function ConversationList({ activeId }: { activeId: number }) {
  const { data, isPending, isError, error, refetch } = useConversations()

  if (isPending) {
    return (
      <div className="space-y-2" aria-busy="true">
        {[0, 1, 2].map((i) => (
          <div key={i} className="h-14 animate-pulse rounded-md bg-slate-200 dark:bg-slate-800" />
        ))}
      </div>
    )
  }
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (data.data.length === 0) return <EmptyState title="No conversations yet" description="Start one to ask questions or get tutored." />

  return (
    <nav aria-label="Conversations">
      <ul className="space-y-1">
        {data.data.map((c) => (
          <li key={c.id}>
            <Link
              to={`/assistant/${c.id}`}
              aria-current={c.id === activeId ? 'page' : undefined}
              className={`block rounded-md px-3 py-2 text-sm ${
                c.id === activeId ? 'bg-indigo-50 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200' : 'hover:bg-slate-100 dark:hover:bg-slate-800'
              }`}
            >
              <span className="block truncate font-medium">{c.title ?? 'New conversation'}</span>
              <span className="block truncate text-xs text-slate-500 dark:text-slate-400">
                {purposeLabel(c.purpose)}
                {c.context && ` · ${c.context.title}`} · {dateFormat.format(new Date(c.updated_at))}
              </span>
            </Link>
          </li>
        ))}
      </ul>
      {data.meta.total > data.data.length && (
        <p className="mt-2 px-3 text-xs text-slate-500">Showing the {data.data.length} most recent conversations.</p>
      )}
    </nav>
  )
}
