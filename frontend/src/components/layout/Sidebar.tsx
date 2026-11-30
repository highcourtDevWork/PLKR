import { NavLink, useLocation } from 'react-router'
import { useRevisionSummary } from '@/features/revision/hooks/useRevision'
import { useUiStore } from '@/stores/ui'

interface NavItem {
  label: string
  to?: string // undefined = module not built yet
  icon: string
  match?: string[] // path prefixes that also mark this item active
}

const main: NavItem[] = [
  { label: 'Dashboard', to: '/', icon: '▣' },
  { label: 'Review', to: '/review', icon: '◷' },
  { label: 'Flashcards', to: '/flashcards', icon: '❏', match: ['/flashcards', '/review/schedules'] },
  { label: 'Learning paths', to: '/paths', icon: '▤', match: ['/paths', '/topics'] },
  { label: 'Notes', to: '/notes', icon: '✎', match: ['/notes'] },
  { label: 'Questions', to: '/questions', icon: '?', match: ['/questions'] },
  { label: 'Quizzes', to: '/quizzes', icon: '✓', match: ['/quizzes'] },
  { label: 'Interviews', icon: '☺' },
  { label: 'English', icon: 'Aa' },
  { label: 'Assistant', to: '/assistant', icon: '✦', match: ['/assistant'] },
  { label: 'Analytics', icon: '▥' },
]

const linkClass = ({ isActive }: { isActive: boolean }) =>
  `flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium ${
    isActive
      ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'
      : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'
  }`

function Item({ item, onNavigate, badge }: { item: NavItem; onNavigate: () => void; badge?: { count: number; label: string } }) {
  const { pathname } = useLocation()
  const icon = <span className="w-5 text-center" aria-hidden="true">{item.icon}</span>
  if (!item.to) {
    return (
      <span className="flex cursor-not-allowed items-center gap-3 rounded-md px-3 py-2 text-sm text-slate-400 dark:text-slate-600" title="Coming soon">
        {icon}
        {item.label}
        <span className="ml-auto text-[10px] uppercase tracking-wide">Soon</span>
      </span>
    )
  }
  return (
    <NavLink
      to={item.to}
      end
      className={({ isActive }) => linkClass({ isActive: isActive || !!item.match?.some((prefix) => pathname.startsWith(prefix)) })}
      onClick={onNavigate}
    >
      {icon}
      {item.label}
      {badge && badge.count > 0 && (
        <>
          <span className="ml-auto rounded-full bg-indigo-600 px-2 text-xs font-semibold text-white" aria-hidden="true">
            {badge.count}
          </span>
          <span className="sr-only">, {badge.label}</span>
        </>
      )}
    </NavLink>
  )
}

export function Sidebar() {
  const { sidebarOpen, setSidebarOpen } = useUiStore()
  const close = () => setSidebarOpen(false)
  const { data: summary } = useRevisionSummary()
  // Everything a session would show now: due items plus the new ones still allowed today.
  const toReview = summary ? summary.due_now + summary.new_available : 0

  return (
    <>
      {sidebarOpen && <div className="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" onClick={close} aria-hidden="true" />}
      <aside
        className={`fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-200 bg-white transition-transform dark:border-slate-800 dark:bg-slate-900 lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex h-14 items-center px-5 text-lg font-bold tracking-tight">
          Learn<span className="text-indigo-600">OS</span>
        </div>
        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-2" aria-label="Main navigation">
          {main.map((item) => (
            <Item
              key={item.label}
              item={item}
              onNavigate={close}
              badge={item.to === '/review' ? { count: toReview, label: `${toReview} to review` } : undefined}
            />
          ))}
        </nav>
        <div className="border-t border-slate-200 px-3 py-3 dark:border-slate-800">
          <Item item={{ label: 'Settings', to: '/settings', icon: '⚙' }} onNavigate={close} />
        </div>
      </aside>
    </>
  )
}
