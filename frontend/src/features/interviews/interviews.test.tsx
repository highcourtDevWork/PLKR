import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { LearningPath } from '@/features/learning-paths/types'
import { renderApp } from '@/test/render'
import { aiUsage, server, testUser } from '@/test/server'
import type { InterviewProfile, InterviewSession, InterviewTurn } from './types'

vi.mock('@/features/workspace/components/CodeEditor', () => ({
  default: ({ value, onChange }: { value: string; onChange: (v: string) => void }) => (
    <textarea aria-label="Code editor" value={value} onChange={(e) => onChange(e.target.value)} />
  ),
}))
vi.mock('@/features/workspace/runners/runCode', () => ({ runCode: vi.fn(), TIME_LIMIT_MS: { javascript: 5000, python: 10000 } }))

const path = (id: number, title: string): LearningPath => ({
  id,
  title,
  description: null,
  level: 'intermediate',
  color: null,
  icon: null,
  position: id,
  is_system: false,
  can_edit: true,
  modules_count: 1,
  topics_count: 10,
  completed_topics_count: 0,
  created_at: '2026-12-01T10:00:00Z',
  updated_at: '2026-12-01T10:00:00Z',
})

const turn = (over: Partial<InterviewTurn> = {}): InterviewTurn => ({
  id: 1,
  position: 0,
  kind: 'question',
  prompt: 'What problem do traits solve?',
  is_coding: false,
  code_language: null,
  answer_text: null,
  code: null,
  time_complexity: null,
  space_complexity: null,
  answered_at: null,
  topic: { id: 50, title: 'Traits' },
  score: null,
  evaluation: null,
  ...over,
})

const session = (over: Partial<InterviewSession> = {}): InterviewSession => ({
  id: 9,
  track: 'php',
  track_label: 'PHP',
  seniority: 'mid',
  status: 'in_progress',
  profile: null,
  settings: { question_count: 5, follow_up_depth: 2, duration_minutes: 30, include_coding: true, learning_path_ids: [2] },
  started_at: '2026-12-14T10:00:00Z',
  expires_at: '2026-12-14T10:30:00Z',
  ended_at: null,
  server_now: '2026-12-14T10:05:00Z',
  overall_score: null,
  report: null,
  current_turn_id: 1,
  turns: [turn()],
  ...over,
})

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    aiUsage(true),
    http.get('/api/v1/learning-paths', () => HttpResponse.json(paginated([path(1, 'System design'), path(2, 'PHP interview preparation'), path(3, 'DSA interview preparation')]))),
    http.get('/api/v1/interview-profiles', () => HttpResponse.json({ data: [] })),
    http.get('/api/v1/interview-sessions', () => HttpResponse.json(paginated([]))),
  )
})

describe('InterviewsPage', () => {
  it('starts an interview with the matching paths pre-selected', async () => {
    let sent: unknown
    server.use(
      http.post('/api/v1/interview-sessions', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: session() }, { status: 201 })
      }),
      http.get('/api/v1/interview-sessions/9', () => HttpResponse.json({ data: session() })),
    )
    const { router } = renderApp('/interviews')
    const user = userEvent.setup()

    await screen.findByRole('heading', { name: 'Mock interviews' }, { timeout: 5000 })
    expect(await screen.findByRole('checkbox', { name: 'PHP interview preparation' })).toBeChecked()

    await user.selectOptions(screen.getByLabelText('Track'), 'dsa') // follows the track until paths are picked by hand
    expect(screen.getByRole('checkbox', { name: 'DSA interview preparation' })).toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'PHP interview preparation' })).not.toBeChecked()
    await user.click(screen.getByRole('radio', { name: 'Senior' }))
    await user.click(screen.getByRole('button', { name: 'Start interview' }))

    await expect.poll(() => router.state.location.pathname).toBe('/interviews/sessions/9')
    expect(sent).toEqual({ track: 'dsa', seniority: 'senior', question_count: 5, follow_up_depth: 2, duration_minutes: 30, include_coding: true, learning_path_ids: [3] })
    expect(await screen.findByText('What problem do traits solve?')).toBeInTheDocument()
  })

  it('saves a profile for a real interview and starts from it', async () => {
    let profileBody: unknown
    let startBody: unknown
    server.use(
      http.post('/api/v1/interview-profiles', async ({ request }) => {
        profileBody = await request.json()
        return HttpResponse.json({ data: { id: 4, name: 'Acme', track: 'php', track_label: 'PHP', seniority: 'mid', target_date: '2027-01-10', settings: session().settings, created_at: '', updated_at: '' } }, { status: 201 })
      }),
      http.post('/api/v1/interview-sessions', async ({ request }) => {
        startBody = await request.json()
        return HttpResponse.json({ data: session() }, { status: 201 })
      }),
      http.get('/api/v1/interview-sessions/9', () => HttpResponse.json({ data: session() })),
    )
    renderApp('/interviews')
    const user = userEvent.setup()

    await user.click(await screen.findByLabelText('Save as a profile (e.g. for a real interview)', {}, { timeout: 5000 }))
    await user.click(screen.getByRole('button', { name: 'Start interview' }))
    expect(await screen.findByText('Name the profile.')).toBeInTheDocument()

    await user.type(screen.getByLabelText('Profile name'), 'Acme')
    await user.type(screen.getByLabelText('Interview date (optional)'), '2027-01-10')
    await user.click(screen.getByRole('button', { name: 'Start interview' }))

    await expect.poll(() => startBody).toEqual({ profile_id: 4 })
    expect(profileBody).toMatchObject({ name: 'Acme', target_date: '2027-01-10', track: 'php' })
  })

  it('lists upcoming interviews with a countdown', async () => {
    const soon = new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10)
    const profile: InterviewProfile = { id: 4, name: 'Acme', track: 'laravel', track_label: 'Laravel', seniority: 'senior', target_date: soon, settings: session().settings, sessions_count: 2, created_at: '', updated_at: '' }
    server.use(http.get('/api/v1/interview-profiles', () => HttpResponse.json({ data: [profile] })))
    renderApp('/interviews')

    expect(await screen.findByText('Acme', {}, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.getByText('in 3 days')).toBeInTheDocument()
    expect(screen.getByText(/practised 2×/)).toBeInTheDocument()
  })
})

describe('InterviewSessionPage', () => {
  it('answers and gets a follow-up, with the time left shown', async () => {
    let sent: unknown
    server.use(
      http.get('/api/v1/interview-sessions/9', () => HttpResponse.json({ data: session() })),
      http.post('/api/v1/interview-sessions/9/answer', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({
          data: session({
            current_turn_id: 2,
            turns: [turn({ answer_text: 'Horizontal reuse.', answered_at: '2026-12-14T10:06:00Z' }), turn({ id: 2, position: 1, kind: 'follow_up', prompt: 'How do you resolve conflicts?' })],
          }),
        })
      }),
    )
    renderApp('/interviews/sessions/9')
    const user = userEvent.setup()

    expect(await screen.findByRole('timer', { name: 'Time left' }, { timeout: 5000 })).toHaveTextContent('25:00')
    await user.type(screen.getByLabelText('Your answer'), 'Horizontal reuse.')
    await user.click(screen.getByRole('button', { name: 'Submit answer' }))

    expect(await screen.findByText('How do you resolve conflicts?')).toBeInTheDocument()
    expect(screen.getByText('Follow-up')).toBeInTheDocument()
    expect(screen.getByText('Horizontal reuse.')).toBeInTheDocument()
    expect(sent).toEqual({ answer_text: 'Horizontal reuse.' })
  })

  it('sends code and complexity for coding questions', async () => {
    let sent: unknown
    const coding = session({ turns: [turn({ is_coding: true, code_language: 'python', prompt: 'Reverse a string.' })] })
    server.use(
      http.get('/api/v1/interview-sessions/9', () => HttpResponse.json({ data: coding })),
      http.post('/api/v1/interview-sessions/9/answer', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: coding })
      }),
    )
    renderApp('/interviews/sessions/9')
    const user = userEvent.setup()

    const editor = await screen.findByLabelText('Code editor', {}, { timeout: 5000 })
    await user.clear(editor)
    await user.type(editor, 'return s.reverse()')
    await user.type(screen.getByLabelText('Time complexity'), 'O(n)')
    await user.type(screen.getByLabelText('Space complexity'), 'O(n)')
    await user.click(screen.getByRole('button', { name: 'Submit answer' }))

    await expect.poll(() => sent).toEqual({ answer_text: null, code: 'return s.reverse()', code_language: 'python', time_complexity: 'O(n)', space_complexity: 'O(n)' })
  })

  it('ends the interview and shows the report', async () => {
    const answered = turn({ answer_text: 'Reuse.', answered_at: '2026-12-14T10:06:00Z' })
    server.use(
      http.get('/api/v1/interview-sessions/9', () => HttpResponse.json({ data: session() })),
      http.post('/api/v1/interview-sessions/9/end', () => HttpResponse.json({ data: session({ status: 'evaluating', current_turn_id: null, turns: [answered] }) })),
      http.post('/api/v1/interview-sessions/9/report', () =>
        HttpResponse.json({
          data: session({
            status: 'completed',
            current_turn_id: null,
            overall_score: 60,
            turns: [{ ...answered, score: 6, evaluation: { feedback: 'Mention conflict resolution.', strengths: [], gaps: ['insteadof'] } }],
            report: {
              closing: null,
              answered: 1,
              asked: 1,
              weak_topics: [{ topic_id: 50, title: 'Traits', average: 5 }],
              rubric: { correctness: 3, depth: 2, communication: 4, problem_solving: 3 },
              summary: 'A fair start.',
              strengths: ['Clear'],
              weaknesses: ['Shallow on conflicts'],
              recommendations: ['Revise trait conflict resolution'],
            },
          }),
        }),
      ),
    )
    renderApp('/interviews/sessions/9')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'End interview' }, { timeout: 5000 }))
    await user.click(within(screen.getByRole('dialog', { name: 'End the interview now?' })).getByRole('button', { name: 'End interview' }))

    const report = await screen.findByRole('region', { name: 'Interview score' })
    expect(within(report).getByText('60')).toBeInTheDocument()
    expect(within(report).getByText('A fair start.')).toBeInTheDocument()
    expect(within(report).getByRole('link', { name: 'Traits · 5/10' })).toHaveAttribute('href', '/topics/50')
    expect(screen.getByText('6/10')).toBeInTheDocument()
    expect(screen.getByText('Mention conflict resolution.')).toBeInTheDocument()
  })
})
