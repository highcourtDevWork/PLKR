import { http, HttpResponse } from 'msw'
import { setupServer } from 'msw/node'
import type { User } from '@/features/auth/types'

export const testUser: User = {
  id: 1,
  name: 'Ada Lovelace',
  email: 'ada@example.com',
  timezone: 'UTC',
  desired_retention: 0.9,
  daily_new_limit: 20,
  daily_review_limit: 200,
  ai_use_notes_context: true,
  study_weekdays: [6, 7],
  study_minutes_per_day: 180,
  settings: {},
  created_at: '2026-11-27T10:00:00Z',
}

/** GET /ai/usage handler. Off by default (like a dev backend without a key); AI tests pass `true`. */
export const aiUsage = (configured: boolean) =>
  http.get('/api/v1/ai/usage', () =>
    HttpResponse.json({
      data: {
        configured,
        provider: 'anthropic',
        model: 'claude-opus-5-5',
        tokens_today: 15320,
        daily_budget: 200000,
        remaining: 184680,
        resets_at: '2026-12-01T23:00:00Z',
      },
    }),
  )

/** Handlers every test gets; tests override per case with server.use(...). */
export const server = setupServer(
  http.get('/sanctum/csrf-cookie', () => new HttpResponse(null, { status: 204 })),
  http.get('/api/v1/me', () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })),
  // The sidebar's Review badge, on every page of the app shell.
  http.get('/api/v1/revision/summary', () => HttpResponse.json({ data: { due_now: 0, new_available: 0 } })),
  // AI availability, checked by every AI button.
  aiUsage(false),
)
