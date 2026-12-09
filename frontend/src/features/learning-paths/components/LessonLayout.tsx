import type { ReactNode } from 'react'

const panel = 'rounded-2xl border-[1.5px] border-slate-300 bg-white p-4 dark:border-slate-800 dark:bg-slate-900'

/**
 * Three columns: course outline | content | side panel. The side columns stick while the content scrolls.
 * Below `xl` the side panel moves under the content; below `lg` the outline goes on top.
 */
export function LessonLayout({ outline, aside, children }: { outline: ReactNode; aside?: ReactNode; children: ReactNode }) {
  return (
    <div className="grid items-start gap-5 lg:grid-cols-[280px_minmax(0,1fr)] xl:grid-cols-[280px_minmax(0,1fr)_320px]">
      <aside className={`${panel} lg:sticky lg:top-24 lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto`}>{outline}</aside>
      <div className={`${panel} min-w-0 p-6 sm:p-8`}>{children}</div>
      {aside && <aside className={`${panel} p-5 lg:col-start-2 xl:sticky xl:top-24 xl:col-start-auto`}>{aside}</aside>}
    </div>
  )
}
