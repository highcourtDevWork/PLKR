import type { ButtonHTMLAttributes } from 'react'
import { Spinner } from './Spinner'

type Variant = 'primary' | 'secondary' | 'danger' | 'ghost'

// Bordered "ink" buttons with a hard offset shadow that presses in on click.
const raised =
  'border-2 border-slate-900 shadow-hard-sm hover:-translate-y-px hover:shadow-hard active:translate-y-px active:shadow-none dark:border-black'

const variants: Record<Variant, string> = {
  primary: `${raised} bg-indigo-200 text-slate-900 hover:bg-indigo-300 focus-visible:outline-indigo-600 dark:bg-indigo-300`,
  secondary: `${raised} bg-white text-slate-900 hover:bg-slate-100 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700`,
  danger: `${raised} bg-rose-200 text-slate-900 hover:bg-rose-300 focus-visible:outline-red-600 dark:bg-rose-300`,
  ghost: 'border-2 border-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800',
}

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant
  loading?: boolean
}

export function Button({ variant = 'primary', loading = false, disabled, className = '', children, ...props }: ButtonProps) {
  return (
    <button
      type="button"
      disabled={disabled || loading}
      className={`inline-flex items-center justify-center gap-2 rounded-lg px-3.5 py-1.5 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60 ${variants[variant]} ${className}`}
      {...props}
    >
      {loading && <Spinner className="size-4" />}
      {children}
    </button>
  )
}
