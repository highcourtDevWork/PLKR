import { useThemeStore, type Theme } from '@/stores/theme'

const next: Record<Theme, Theme> = { light: 'dark', dark: 'system', system: 'light' }
const icons: Record<Theme, string> = { light: '☀', dark: '☾', system: '◐' }

export function ThemeToggle() {
  const { theme, setTheme } = useThemeStore()
  return (
    <button
      type="button"
      onClick={() => setTheme(next[theme])}
      className="grid size-9 place-items-center rounded-lg border-[1.5px] border-slate-900 bg-white text-base leading-none text-slate-700 hover:shadow-hard-sm dark:border-black dark:bg-slate-900 dark:text-slate-300"
      title={`Theme: ${theme} (click to change)`}
      aria-label={`Theme: ${theme}. Switch to ${next[theme]}`}
    >
      <span aria-hidden="true">{icons[theme]}</span>
    </button>
  )
}
