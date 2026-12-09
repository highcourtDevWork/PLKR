import { Outlet } from 'react-router'
import { Topbar } from '@/components/layout/Topbar'

export function AppLayout() {
  return (
    <div className="min-h-screen">
      <Topbar />
      <main className="mx-auto max-w-[1600px] px-4 py-8 sm:px-6">
        <Outlet />
      </main>
    </div>
  )
}
