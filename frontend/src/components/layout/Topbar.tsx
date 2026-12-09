import { useCallback, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useLogout, useMe } from '@/features/auth/hooks/useAuth'
import { SearchDialog } from '@/features/search/components/SearchDialog'
import { useSearchShortcut } from '@/features/search/hooks/useSearchShortcut'
import { useUiStore } from '@/stores/ui'
import { Button } from '../ui/Button'
import { MainNav, MobileNav } from './MainNav'
import { ThemeToggle } from './ThemeToggle'

export function Topbar() {
  const { sidebarOpen, setSidebarOpen } = useUiStore()
  const { data: user } = useMe()
  const logout = useLogout()
  const navigate = useNavigate()
  const [searching, setSearching] = useState(false)
  useSearchShortcut(useCallback(() => setSearching(true), []))

  return (
    <header className="sticky top-0 z-20 border-b-[1.5px] border-slate-300 bg-slate-50/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90">
      <div className="mx-auto flex h-16 max-w-[1600px] items-center gap-3 px-4 sm:px-6">
        <button
          type="button"
          className="rounded-lg border-2 border-slate-900 p-1.5 leading-none shadow-hard-sm lg:hidden dark:border-black"
          onClick={() => setSidebarOpen(!sidebarOpen)}
          aria-label="Open navigation"
          aria-expanded={sidebarOpen}
        >
          ☰
        </button>
        <Link to="/" className="mr-3 flex items-center gap-2 text-lg font-extrabold tracking-tight">
          <span
            className="grid size-8 place-items-center rounded-lg border-2 border-slate-900 bg-indigo-200 text-sm shadow-hard-sm dark:border-black"
            aria-hidden="true"
          >
            ◫
          </span>
          <span>
            Learn<span className="underline decoration-indigo-400 decoration-4 underline-offset-2">OS</span>
          </span>
        </Link>
        <MainNav />
        <div className="ml-auto flex items-center gap-2">
          <button
            type="button"
            onClick={() => setSearching(true)}
            className="flex items-center gap-2 rounded-lg border-[1.5px] border-slate-900 bg-white px-3 py-1.5 text-sm text-slate-500 hover:shadow-hard-sm xl:w-72 dark:border-black dark:bg-slate-900 dark:text-slate-400"
          >
            <span aria-hidden="true">⌕</span>
            <span className="hidden sm:inline">Search lessons & notes…</span>
            <span className="sr-only sm:hidden">Search</span>
            <kbd className="ml-auto hidden rounded border border-slate-300 px-1.5 font-sans text-xs text-slate-500 sm:inline dark:border-slate-700">
              Ctrl K
            </kbd>
          </button>
          <ThemeToggle />
          {user && (
            <span className="hidden max-w-32 truncate rounded-lg border-2 border-slate-900 bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white 2xl:inline dark:border-black">
              {user.name}
            </span>
          )}
          <Button variant="ghost" loading={logout.isPending} onClick={() => logout.mutate(undefined, { onSettled: () => navigate('/login') })}>
            Log out
          </Button>
        </div>
      </div>
      <MobileNav />
      {searching && <SearchDialog onClose={() => setSearching(false)} />}
    </header>
  )
}
