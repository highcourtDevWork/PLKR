const MINUTE = 60
const HOUR = 3600
const DAY = 86400

/** Compact interval for rating buttons and due dates: "1m", "10m", "5h", "2d", "3mo", "1.5y". */
export function formatInterval(seconds: number): string {
  const s = Math.max(0, seconds)
  if (s < MINUTE) return '<1m'
  if (s < HOUR) return `${Math.round(s / MINUTE)}m`
  if (s < DAY) return `${Math.round(s / HOUR)}h`
  const days = s / DAY
  if (days < 30) return `${Math.round(days)}d`
  if (days < 365) return `${Math.round(days / 30)}mo`
  return `${Number((days / 365).toFixed(1))}y`
}

/** "in 2d", "due now" or "3d overdue", relative to `now` (ms). */
export function formatDue(dueAt: string, now = Date.now()): string {
  const diff = (Date.parse(dueAt) - now) / 1000
  if (Math.abs(diff) < MINUTE) return 'due now'
  return diff > 0 ? `in ${formatInterval(diff)}` : `${formatInterval(-diff)} overdue`
}

/** "7 min", "2 h", "3 days": for "Next card due in …". */
export function formatWait(seconds: number): string {
  const s = Math.max(0, seconds)
  if (s < HOUR) return `${Math.max(1, Math.ceil(s / MINUTE))} min`
  if (s < DAY) return `${Math.round(s / HOUR)} h`
  const days = Math.round(s / DAY)
  return `${days} ${days === 1 ? 'day' : 'days'}`
}
