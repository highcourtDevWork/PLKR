// Plan dates are the user's local calendar dates (YYYY-MM-DD); format them as UTC so no time zone shifts the day.
const dayFormat = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' })
const shortFormat = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' })
const longFormat = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })

const asDate = (date: string) => new Date(`${date}T00:00:00Z`)

/** "Sat 12 Dec" */
export const formatDay = (date: string) => dayFormat.format(asDate(date))

/** "7 Dec – 13 Dec 2026" */
export const formatWeek = (start: string, end: string) => `${shortFormat.format(asDate(start))} – ${longFormat.format(asDate(end))}`

/** "saturday" → "Saturday" */
export const weekdayLabel = (weekday: string) => weekday.charAt(0).toUpperCase() + weekday.slice(1)

export const formatMinutes = (minutes: number) => (minutes >= 60 ? `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}` : `${minutes} min`)
