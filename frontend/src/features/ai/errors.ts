import { toApiError } from '@/lib/errors'

/**
 * Message for a failed AI call. 503 (no key), 429 (throttle or daily budget) and 502 (provider failed,
 * nothing stored) arrive with readable messages from lib/errors; a few statuses get AI-specific wording.
 */
export function aiErrorMessage(error: unknown, notFound = 'This topic no longer exists or is not visible to you.'): string {
  const e = toApiError(error)
  if (e.status === 404) return notFound
  if (e.status === 502) return 'The AI request failed and nothing was saved. Please try again.'
  if (e.status === 503) return 'AI is not configured on the server.'
  return e.message
}
