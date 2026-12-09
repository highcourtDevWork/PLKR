import { Outlet } from 'react-router'
import { ThemeToggle } from '@/components/layout/ThemeToggle'

export function AuthLayout() {
  return (
    <div className="flex min-h-screen flex-col items-center justify-center px-4 py-12">
      <div className="absolute top-4 right-4">
        <ThemeToggle />
      </div>
      <div className="mb-8 text-2xl font-bold tracking-tight">
        Learn<span className="text-indigo-600">OS</span>
      </div>
      <div className="w-full max-w-sm rounded-xl bg-white p-8 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
        <Outlet />
      </div>
    </div>
  )
}
