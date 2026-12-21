import { useState } from 'react'
import { NavLink, useLocation } from 'react-router'
import { useRevisionSummary } from '@/features/revision/hooks/useRevision'
import { useUiStore } from '@/stores/ui'

interface NavItem {
  label: string
  to?: string // undefined = module not built yet
  icon: string
  match?: string[] // path prefixes that also mark this item active
}

// Shown as tabs in the top bar.
const primary: NavItem[] = [
  { label: 'Dashboard', to: '/', icon: '▣' },
  { label: 'Weekend', to: '/weekend', icon: '◩', match: ['/weekend'] },
  { label: 'Learn', to: '/paths', icon: '▤', match: ['/paths', '/topics'] },
  { label: 'Review', to: '/review', icon: '◷' },
  { label: 'Notes', to: '/notes', icon: '✎', match: ['/notes'] },
  { label: 'Questions', to: '/questions', icon: '?', match: ['/questions'] },
  { label: 'Quizzes', to: '/quizzes', icon: '✓', match: ['/quizzes'] },
]

// Behind "More" on wide screens.
const secondary: NavItem[] = [
  { label: 'Flashcards', to: '/flashcards', icon: '❏', match: ['/flashcards', '/review/schedules'] },
  { label: 'Assistant', to: '/assistant', icon: '✦', match: ['/assistant'] },
  { label: 'Interviews', to: '/interviews', icon: '☺', match: ['/interviews'] },
  { label: 'English', to: '/english', icon: 'Aa', match: ['/english'] },
  { label: 'Analytics', icon: '▥' },
  { label: 'Settings', to: '/settings', icon: '⚙' },
]

const tabClass = (active: boolean) =>
  `flex items-center gap-2 rounded-lg border-2 px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition ${
    active
      ? 'border-slate-900 bg-indigo-200 text-slate-900 shadow-hard-sm dark:border-black dark:bg-indigo-300'
      : 'border-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'
  }`

function useIsActive() {
  const { pathname } = useLocation()
  return (item: NavItem) =>
    !!item.to && (pathname === item.to || !!item.match?.some((prefix) => pathname.startsWith(prefix)))
}

function Item({ item, onNavigate, badge }: { item: NavItem; onNavigate?: () => void; badge?: number }) {
  const isActive = useIsActive()
  const icon = (
    <span className="w-4 text-center" aria-hidden="true">
      {item.icon}
    </span>
  )
  if (!item.to) {
    return (
      <span className={`${tabClass(false)} cursor-not-allowed opacity-50 hover:bg-transparent`} title="Coming soon">
        {icon}
        {item.label}
        <span className="ml-auto text-[10px] uppercase tracking-wide">Soon</span>
      </span>
    )
  }
  return (
    <NavLink to={item.to} end className={tabClass(isActive(item))} onClick={onNavigate}>
      {icon}
      {item.label}
      {!!badge && (
        <>
          <span className="rounded-full border-[1.5px] border-slate-900 bg-amber-200 px-1.5 text-xs text-slate-900" aria-hidden="true">
            {badge}
          </span>
          <span className="sr-only">, {badge} to review</span>
        </>
      )}
    </NavLink>
  )
}

function useReviewCount() {
  const { data: summary } = useRevisionSummary()
  // Everything a session would show now: due items plus the new ones still allowed today.
  return summary ? summary.due_now + summary.new_available : 0
}

/** Tabs for wide screens; the rest sit in a "More" menu. */
export function MainNav() {
  const toReview = useReviewCount()
  const isActive = useIsActive()
  const [moreOpen, setMoreOpen] = useState(false)
  const close = () => setMoreOpen(false)

  return (
    <nav className="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
      {primary.map((item) => (
        <Item key={item.label} item={item} badge={item.to === '/review' ? toReview : undefined} />
      ))}
      <div className="relative">
        <button
          type="button"
          className={tabClass(secondary.some(isActive))}
          aria-expanded={moreOpen}
          onClick={() => setMoreOpen((open) => !open)}
        >
          More <span aria-hidden="true">▾</span>
        </button>
        {moreOpen && (
          <>
            <div className="fixed inset-0 z-30" onClick={close} aria-hidden="true" />
            <div className="absolute left-0 z-40 mt-2 w-52 space-y-1 rounded-xl border-2 border-slate-900 bg-white p-2 shadow-hard dark:border-black dark:bg-slate-900">
              {secondary.map((item) => (
                <Item key={item.label} item={item} onNavigate={close} />
              ))}
            </div>
          </>
        )}
      </div>
    </nav>
  )
}

/** Every item in one list, opened from the hamburger below the `lg` breakpoint. */
export function MobileNav() {
  const { sidebarOpen, setSidebarOpen } = useUiStore()
  const toReview = useReviewCount()
  if (!sidebarOpen) return null
  const close = () => setSidebarOpen(false)

  return (
    <>
      <div className="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" onClick={close} aria-hidden="true" />
      <nav
        className="fixed inset-x-3 top-16 z-40 grid max-h-[80vh] gap-1 overflow-y-auto rounded-xl border-2 border-slate-900 bg-white p-2 shadow-hard sm:grid-cols-2 lg:hidden dark:border-black dark:bg-slate-900"
        aria-label="Mobile navigation"
      >
        {[...primary, ...secondary].map((item) => (
          <Item key={item.label} item={item} onNavigate={close} badge={item.to === '/review' ? toReview : undefined} />
        ))}
      </nav>
    </>
  )
}
