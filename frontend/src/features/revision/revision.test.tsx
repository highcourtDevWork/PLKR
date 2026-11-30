import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import type { QuizAttemptDetail } from '@/features/quizzes/types'
import { renderApp } from '@/test/render'
import { server, testUser } from '@/test/server'
import { formatInterval } from './format'
import type { Flashcard, Queue, QueueItem, ReviewOutcome, Schedule } from './types'

const NOW = '2026-11-30T20:00:00Z'

const schedule = (id: number, over: Partial<Schedule> = {}): Schedule => ({
  id,
  item_type: 'flashcard',
  flashcard_id: id,
  question_id: null,
  topic_id: 100,
  state: 'new',
  step: 0,
  stability: null,
  difficulty: null,
  due_at: NOW,
  last_reviewed_at: null,
  reps: 0,
  lapses: 0,
  is_suspended: false,
  retrievability: null,
  forgetting_risk: null,
  risk: null,
  created_at: NOW,
  ...over,
})

const projections: QueueItem['projections'] = [
  { rating: 1, state: 'learning', interval_seconds: 60, due_at: NOW },
  { rating: 2, state: 'learning', interval_seconds: 360, due_at: NOW },
  { rating: 3, state: 'learning', interval_seconds: 600, due_at: NOW },
  { rating: 4, state: 'review', interval_seconds: 172800, due_at: NOW },
]

const cardItem = (id: number, front: string, back: string): QueueItem => ({
  schedule: schedule(id),
  topic: { id: 100, title: 'Eager loading' },
  flashcard: { id, front, back, hint: null, note_id: null },
  question: null,
  projections,
})

const choiceItem: QueueItem = {
  schedule: schedule(50, { item_type: 'question', flashcard_id: null, question_id: 5 }),
  topic: { id: 100, title: 'Eager loading' },
  flashcard: null,
  question: {
    id: 5,
    type: 'single_choice',
    category: 'concept',
    difficulty: 2,
    stem: 'Which method eager-loads a relation?',
    code_language: null,
    starter_code: null,
    options: [
      { id: 101, body: 'with()' },
      { id: 102, body: 'all()' },
    ],
    expected_answer: null,
    explanation: null,
  },
  projections,
}

const openItem: QueueItem = {
  ...choiceItem,
  schedule: schedule(60, { item_type: 'question', flashcard_id: null, question_id: 6 }),
  question: { ...choiceItem.question!, id: 6, type: 'short_answer', stem: 'What is N+1?', options: [], expected_answer: 'One query per row.', explanation: null },
}

const queue = (items: QueueItem[], next_due_at: string | null = null): Queue => ({
  data: items,
  meta: { counts: { due: 0, new: items.length, total: items.length }, next_due_at, server_now: NOW },
})

const outcome = (s: Schedule, over: Partial<ReviewOutcome> = {}): ReviewOutcome => ({ schedule: s, rating: 3, submitted_rating: 3, forced_again: false, result: null, ...over })

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })))
})

describe('formatInterval', () => {
  it('formats projected intervals compactly', () => {
    expect([60, 600, 7200, 172800, 7776000, 47304000].map(formatInterval)).toEqual(['1m', '10m', '2h', '2d', '3mo', '1.5y'])
  })
})

describe('Review session', () => {
  it('reveals with Space, rates with the number keys and refetches when the batch is done', async () => {
    const reviews: Record<string, unknown>[] = []
    let fetches = 0
    server.use(
      http.get('/api/v1/revision/queue', () => {
        fetches++
        return HttpResponse.json(fetches === 1 ? queue([cardItem(1, 'What does `with()` do?', 'Eager-loads a relation'), cardItem(2, 'What is a pivot?', 'A join table')]) : queue([]))
      }),
      http.post('/api/v1/revision/reviews', async ({ request }) => {
        const body = (await request.json()) as Record<string, unknown>
        reviews.push(body)
        return HttpResponse.json({ data: outcome(schedule(body.schedule_id as number), { rating: body.rating as 1 }) })
      }),
    )
    renderApp('/review')
    const user = userEvent.setup()

    expect(await screen.findByText('with()', {}, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.queryByText('Eager-loads a relation')).not.toBeInTheDocument()
    expect(screen.getByText('0 / 2')).toBeInTheDocument()

    await user.keyboard(' ')
    expect(await screen.findByText('Eager-loads a relation')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Good, next in 10m' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Easy, next in 2d' })).toBeInTheDocument()

    await user.keyboard('3')
    expect(await screen.findByText('What is a pivot?')).toBeInTheDocument()
    expect(screen.getByText('1 / 2')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Show answer' }))
    await user.click(screen.getByRole('button', { name: 'Again, next in 1m' }))

    expect(await screen.findByText('All done for today')).toBeInTheDocument()
    expect(screen.getByText(/You reviewed 2 items this session/)).toBeInTheDocument()
    expect(fetches).toBe(2)
    expect(reviews).toEqual([
      { schedule_id: 1, rating: 3, duration_ms: expect.any(Number) },
      { schedule_id: 2, rating: 1, duration_ms: expect.any(Number) },
    ])
  })

  it('shows when the next learning step is due', async () => {
    server.use(http.get('/api/v1/revision/queue', () => HttpResponse.json(queue([], '2026-11-30T20:07:00Z'))))
    renderApp('/review')

    expect(await screen.findByText('Nothing due right now', {}, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.getByText(/Next card due in 7 min/)).toBeInTheDocument()
  })

  it('sends the chosen option and says when a wrong answer was recorded as Again', async () => {
    let sent: Record<string, unknown> | undefined
    server.use(
      http.get('/api/v1/revision/queue', () => HttpResponse.json(queue([choiceItem]))),
      http.post('/api/v1/revision/reviews', async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({
          data: outcome(choiceItem.schedule, {
            rating: 1,
            submitted_rating: 4,
            forced_again: true,
            result: {
              is_correct: false,
              correct_option_ids: [101],
              options: [
                { id: 101, body: 'with()', is_correct: true, explanation: 'One extra query.' },
                { id: 102, body: 'all()', is_correct: false, explanation: null },
              ],
              expected_answer: null,
              explanation: 'Eager loading avoids N+1.',
              references: [],
            },
          }),
        })
      }),
    )
    renderApp('/review')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('radio', { name: 'all()' }, { timeout: 5000 }))
    // no Again for choice questions: a wrong answer becomes Again by itself
    await user.click(screen.getByRole('button', { name: 'Check' }))
    expect(screen.queryByRole('button', { name: /^Again/ })).not.toBeInTheDocument()
    await user.keyboard('4')

    expect(await screen.findByText(/Recorded as/)).toHaveTextContent('Recorded as Again because the answer was wrong')
    expect(screen.getByText('✗ Wrong answer')).toBeInTheDocument()
    expect(screen.getByText('One extra query.')).toBeInTheDocument()
    expect(screen.getByText('Eager loading avoids N+1.')).toBeInTheDocument()
    expect(sent).toEqual({ schedule_id: 50, rating: 4, duration_ms: expect.any(Number), answer: [102] })
    expect(screen.getByRole('button', { name: 'Next' })).toBeInTheDocument()
  })

  it('ignores the shortcuts while typing an answer', async () => {
    let posted = false
    server.use(
      http.get('/api/v1/revision/queue', () => HttpResponse.json(queue([openItem]))),
      http.post('/api/v1/revision/reviews', () => {
        posted = true
        return HttpResponse.json({ data: outcome(openItem.schedule) })
      }),
    )
    renderApp('/review')
    const user = userEvent.setup()

    const answer = await screen.findByLabelText(/Type your answer/, {}, { timeout: 5000 })
    await user.type(answer, 'one 1 3 per row ')

    expect(answer).toHaveValue('one 1 3 per row ')
    expect(screen.queryByText('One query per row.')).not.toBeInTheDocument()
    expect(posted).toBe(false)

    await user.click(screen.getByRole('button', { name: 'Show answer' }))
    expect(screen.getByText('One query per row.')).toBeInTheDocument()
    expect(within(screen.getByRole('region', { name: 'Your answer' })).getByText('one 1 3 per row')).toBeInTheDocument()
  })
})

describe('SchedulesPage', () => {
  it('filters by state and suspends an item', async () => {
    const queries: string[] = []
    let patched: unknown
    const item = schedule(40, { state: 'review', risk: 'high', reps: 4, lapses: 1, item: { id: 40, text: 'What does `with()` do?', question_type: null }, topic: { id: 100, title: 'Eager loading' } })
    server.use(
      http.get('/api/v1/revision/forecast', () => HttpResponse.json({ data: [{ date: '2026-11-30', due: 3 }, { date: '2026-12-01', due: 1 }], meta: { timezone: 'UTC' } })),
      http.get('/api/v1/revision/schedules', ({ request }) => {
        queries.push(new URL(request.url).search)
        return HttpResponse.json(paginated([item]))
      }),
      http.patch('/api/v1/revision/schedules/40', async ({ request }) => {
        patched = await request.json()
        return HttpResponse.json({ data: { ...item, is_suspended: true } })
      }),
    )
    renderApp('/review/schedules')
    const user = userEvent.setup()

    const link = await screen.findByRole('link', { name: 'What does with() do?' })
    expect(link).toHaveAttribute('href', '/flashcards/40')
    const row = within(link.closest('li')!)
    expect(row.getByText('High risk')).toBeInTheDocument()
    expect(row.getByText('4 reps · 1 lapses')).toBeInTheDocument()
    expect(await screen.findByLabelText('Today: 3 due')).toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText('State'), 'review')
    await expect.poll(() => queries.at(-1)).toContain('filter%5Bstate%5D=review')

    await user.click(screen.getByRole('button', { name: 'Suspend' }))
    await expect.poll(() => patched).toEqual({ is_suspended: true })
  })
})

describe('Flashcard editor', () => {
  it('validates, then maps server errors onto the fields', async () => {
    let sent: unknown
    server.use(
      http.post('/api/v1/flashcards', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ message: 'Invalid.', errors: { hint: ['The hint field must not be greater than 255 characters.'] } }, { status: 422 })
      }),
    )
    renderApp('/flashcards/new')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Create flashcard' }, { timeout: 5000 }))
    expect(await screen.findByText('Write the front of the card.')).toBeInTheDocument()
    expect(screen.getByText('Write the back of the card.')).toBeInTheDocument()
    expect(sent).toBeUndefined()

    await user.type(screen.getByLabelText('Front'), 'What is N+1?')
    await user.type(screen.getByLabelText('Back'), 'One query per row.')
    await user.type(screen.getByLabelText('Hint (optional)'), 'loops')
    await user.click(screen.getByRole('button', { name: 'Create flashcard' }))

    expect(await screen.findByText('The hint field must not be greater than 255 characters.')).toBeInTheDocument()
    expect(screen.getByLabelText('Hint (optional)')).toHaveAttribute('aria-invalid', 'true')
    expect(sent).toEqual({ front: 'What is N+1?', back: 'One query per row.', hint: 'loops', topic_id: null })
  })
})

describe('Quiz results', () => {
  it('adds the wrong answers to revision', async () => {
    let sent: unknown
    const attempt: QuizAttemptDetail = {
      id: 7,
      quiz_id: null,
      title: 'Quick quiz',
      scope: { type: 'topic', id: 100, title: 'Eager loading' },
      mode: 'practice',
      status: 'graded',
      timed_out: false,
      started_at: NOW,
      expires_at: null,
      submitted_at: NOW,
      question_count: 2,
      correct_count: 1,
      score: 1,
      max_score: 2,
      percentage: 50,
      server_now: NOW,
      answered_count: 2,
      questions: [11, 12].map((id, i) => ({
        position: i,
        question: { id, type: 'single_choice', category: 'concept', difficulty: 2, stem: `Question ${id}`, code_language: null, starter_code: null, options: [{ id: id * 10, body: 'A' }] },
        answer: { selected_option_ids: [id * 10], answer_text: null, answered_at: NOW },
        result: { is_correct: i === 0, score: i === 0 ? 1 : 0, graded_by: 'auto', ai_feedback: null, correct_option_ids: i === 0 ? [id * 10] : [], expected_answer: null, explanation: null, references: [] },
      })),
    }
    server.use(
      http.get('/api/v1/quiz-attempts/7', () => HttpResponse.json({ data: attempt })),
      http.post('/api/v1/revision/enroll', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: { enrolled: 1, already_enrolled: 0 } })
      }),
    )
    renderApp('/quizzes/attempts/7')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Add the wrong one to revision' }, { timeout: 5000 }))

    expect(await screen.findByText(/Added 1 to revision/)).toBeInTheDocument()
    expect(sent).toEqual({ question_ids: [12] })
  })
})

describe('Note → flashcards', () => {
  it('creates several cards from a note', async () => {
    let sent: unknown
    const created = (id: number): Flashcard => ({
      id,
      topic_id: null,
      topic: null,
      note_id: 1,
      front: 'f',
      back: 'b',
      hint: null,
      source: 'manual',
      is_system: false,
      can_edit: true,
      schedule: { id, state: 'new', due_at: NOW, is_suspended: false },
      created_at: NOW,
      updated_at: NOW,
    })
    server.use(
      http.get('/api/v1/tags', () => HttpResponse.json({ data: [] })),
      http.get('/api/v1/notes/1', () =>
        HttpResponse.json({
          data: { id: 1, title: 'Eager loading', kind: 'general', is_pinned: false, source: 'manual', topic_id: null, topic: null, tags: [], body: '# Eager', created_at: NOW, updated_at: NOW },
        }),
      ),
      http.post('/api/v1/notes/1/flashcards', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: [created(1), created(2)] }, { status: 201 })
      }),
    )
    renderApp('/notes/1')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Make flashcards' }, { timeout: 5000 }))
    const dialog = await screen.findByRole('dialog', { name: 'Make flashcards' })
    await user.type(within(dialog).getByLabelText('Card 1 front'), 'What does with() do?')
    await user.type(within(dialog).getByLabelText('Card 1 back'), 'Eager-loads')
    await user.click(within(dialog).getByRole('button', { name: '+ Add card' }))
    await user.type(within(dialog).getByLabelText('Card 2 front'), 'What is N+1?')
    await user.type(within(dialog).getByLabelText('Card 2 back'), 'One query per row')
    await user.click(within(dialog).getByRole('button', { name: 'Create 2 cards' }))

    expect(await screen.findByText(/Created 2 flashcards/)).toBeInTheDocument()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(sent).toEqual({
      cards: [
        { front: 'What does with() do?', back: 'Eager-loads', hint: null },
        { front: 'What is N+1?', back: 'One query per row', hint: null },
      ],
    })
  })
})
