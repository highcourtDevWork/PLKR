import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import type { LearningPath } from '@/features/learning-paths/types'
import { renderApp } from '@/test/render'
import { aiUsage, server, testUser } from '@/test/server'
import type { CurrentWeek, PlanTopic, WeekReport, WeeklyPlan } from './types'

const week: CurrentWeek['meta'] = {
  week_start: '2026-12-07',
  week_end: '2026-12-13',
  learn_days: [{ date: '2026-12-12', weekday: 'saturday' }],
  practice_day: { date: '2026-12-13', weekday: 'sunday' },
  study_minutes_per_day: 180,
}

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
  modules_count: 3,
  topics_count: 10,
  completed_topics_count: 2,
  created_at: '2026-12-01T10:00:00Z',
  updated_at: '2026-12-01T10:00:00Z',
})

const topic = (over: Partial<PlanTopic>): PlanTopic => ({
  id: 1,
  topic_id: 101,
  title: 'Closures',
  summary: null,
  estimated_minutes: 60,
  module: { id: 11, title: 'Core JavaScript' },
  learning_path: { id: 1, title: 'JavaScript interview preparation' },
  is_deleted: false,
  day: 'learn',
  reason: 'new',
  status: 'not_started',
  question_count: 4,
  ...over,
})

const plan = (over: Partial<WeeklyPlan> = {}): WeeklyPlan => ({
  id: 5,
  ...week,
  status: 'active',
  learning_paths: [{ id: 1, title: 'JavaScript interview preparation' }],
  topics: [
    topic({}),
    topic({ id: 2, topic_id: 102, title: 'The event loop', reason: 'continue', status: 'completed' }),
    topic({ id: 3, topic_id: 103, title: 'Indexes', day: 'practice', reason: 'weak', learning_path: { id: 2, title: 'MySQL' }, question_count: 0 }),
  ],
  assessment: null,
  report: null,
  coach_summary: null,
  completed_at: null,
  created_at: '2026-12-12T04:30:00Z',
  ...over,
})

const report: WeekReport = {
  week_start: '2026-12-07',
  topics_planned: 3,
  topics_completed: 2,
  assessment: { attempt_id: 9, status: 'graded', score_percent: 75, correct_count: 15, question_count: 20 },
  previous_score_percent: 60,
  reviews: { count: 42, again: 5 },
  answers: 20,
  topics: [],
  weak_topics: [{ topic_id: 103, title: 'Indexes', accuracy: 0.4 }],
  recommendations: [
    { type: 'revise', topic_id: 103, text: 'Revise “Indexes” (40% correct this week) and add its questions to your revision queue.' },
    { type: 'carry_over', topic_id: 101, text: 'Finish “Closures” next weekend. It moves into your next plan.' },
  ],
}

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })))
})

describe('WeekendPage', () => {
  it('plans the weekend from up to three focus paths', async () => {
    let current: WeeklyPlan | null = null
    let sent: unknown
    server.use(
      http.get('/api/v1/weekly-plans/current', () => HttpResponse.json({ data: current, meta: week })),
      http.get('/api/v1/learning-paths', () =>
        HttpResponse.json(paginated([path(1, 'JavaScript interview preparation'), path(2, 'MySQL'), path(3, 'React'), path(4, 'DevOps')])),
      ),
      http.post('/api/v1/weekly-plans', async ({ request }) => {
        sent = await request.json()
        current = plan()
        return HttpResponse.json({ data: current }, { status: 201 })
      }),
    )
    renderApp('/weekend')
    const user = userEvent.setup()

    expect(await screen.findByRole('heading', { name: /Plan the week of/ }, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.getByText(/about 3 h a day/)).toBeInTheDocument()

    await user.click(await screen.findByRole('checkbox', { name: 'JavaScript interview preparation' }))
    await user.click(screen.getByRole('checkbox', { name: 'MySQL' }))
    await user.click(screen.getByRole('checkbox', { name: 'React' }))
    expect(screen.getByRole('checkbox', { name: 'DevOps' })).toBeDisabled() // three at most
    await user.click(screen.getByRole('checkbox', { name: 'React' }))
    await user.click(screen.getByRole('button', { name: 'Plan this weekend' }))

    expect(sent).toEqual({ learning_path_ids: [1, 2] })
    expect(await screen.findByRole('heading', { name: 'Saturday · Learn' })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Sunday · Practice' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Closures' })).toHaveAttribute('href', '/topics/101')
    expect(screen.getByText('Weak spot')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'No questions yet' })).toHaveAttribute('href', '/topics/103?tab=questions')
    expect(screen.getByText(/1 of 3 topics completed/)).toBeInTheDocument()
  })

  it('starts the weekly assessment and opens it', async () => {
    server.use(
      http.get('/api/v1/weekly-plans/current', () => HttpResponse.json({ data: plan(), meta: week })),
      http.post('/api/v1/weekly-plans/5/assessment', () => HttpResponse.json({ data: { attempt_id: 31 } }, { status: 201 })),
    )
    const { router } = renderApp('/weekend')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Start assessment' }, { timeout: 5000 }))

    await expect.poll(() => router.state.location.pathname).toBe('/quizzes/attempts/31')
  })

  it('finishes the week, shows the report and asks the AI coach', async () => {
    let current = plan({ assessment: { attempt_id: 9, status: 'graded', question_count: 20, correct_count: 15, percentage: 75, expires_at: null } })
    server.use(
      aiUsage(true),
      http.get('/api/v1/weekly-plans/current', () => HttpResponse.json({ data: current, meta: week })),
      http.post('/api/v1/weekly-plans/5/complete', () => {
        current = { ...current, status: 'completed', report, completed_at: '2026-12-13T12:00:00Z' }
        return HttpResponse.json({ data: current })
      }),
      http.post('/api/v1/weekly-plans/5/coach', () => {
        current = { ...current, coach_summary: '## How the week went\nGood progress.' }
        return HttpResponse.json({ data: current })
      }),
    )
    renderApp('/weekend')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Finish week' }, { timeout: 5000 }))
    await user.click(within(screen.getByRole('dialog', { name: 'Finish this week?' })).getByRole('button', { name: 'Finish week' }))

    const reportSection = await screen.findByRole('region', { name: 'Week report' })
    expect(within(reportSection).getByText('75%')).toBeInTheDocument()
    expect(within(reportSection).getByText('▲ 15 points vs last week')).toBeInTheDocument()
    expect(within(reportSection).getByRole('link', { name: 'Indexes · 40%' })).toHaveAttribute('href', '/topics/103')
    expect(within(reportSection).getByText(/Finish “Closures” next weekend/)).toBeInTheDocument()
    expect(await within(reportSection).findByRole('heading', { name: 'How the week went' })).toBeInTheDocument()
    expect(screen.getByText('Finished')).toBeInTheDocument()
  })
})

describe('WeekHistoryPage', () => {
  it('lists past weeks with the score change', async () => {
    server.use(
      http.get('/api/v1/weekly-plans', () =>
        HttpResponse.json(
          paginated([
            plan({ id: 6, status: 'completed', topics: undefined, report }),
            plan({
              id: 5,
              week_start: '2026-11-30',
              week_end: '2026-12-06',
              status: 'completed',
              topics: undefined,
              report: { ...report, assessment: { ...report.assessment!, score_percent: 60 } },
            }),
          ]),
        ),
      ),
    )
    renderApp('/weekend/history')

    const weeks = await screen.findAllByRole('link', { name: /^Week of/ }, { timeout: 5000 })
    expect(weeks.map((w) => w.getAttribute('href'))).toEqual(['/weekend/6', '/weekend/5'])
    expect(screen.getByText('75%')).toBeInTheDocument()
    expect(screen.getByText('▲ 15')).toBeInTheDocument()
    expect(screen.getAllByText('2 / 3 topics')).toHaveLength(2)
  })
})

describe('Weekend settings', () => {
  it('saves the study days and minutes per day', async () => {
    let sent: unknown
    server.use(
      http.patch('/api/v1/me/settings', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: { ...testUser, study_weekdays: [5, 6, 7], study_minutes_per_day: 120 } })
      }),
    )
    renderApp('/settings')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('checkbox', { name: 'Fri' }, { timeout: 5000 }))
    const minutes = screen.getByLabelText('Minutes per study day')
    await user.clear(minutes)
    await user.type(minutes, '120')
    await user.click(screen.getByRole('button', { name: 'Save weekend settings' }))

    await expect.poll(() => sent).toEqual({ study_weekdays: [5, 6, 7], study_minutes_per_day: 120 })
  })
})
