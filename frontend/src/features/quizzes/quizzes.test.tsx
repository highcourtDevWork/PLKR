import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import { renderApp } from '@/test/render'
import { server, testUser } from '@/test/server'
import type { AttemptQuestion, QuizAttemptDetail } from './types'

const choice: AttemptQuestion = {
  position: 0,
  question: {
    id: 11,
    type: 'single_choice',
    category: 'concept',
    difficulty: 2,
    stem: 'Which method eager-loads?',
    code_language: null,
    starter_code: null,
    options: [
      { id: 101, body: '`with()`' },
      { id: 102, body: '`all()`' },
    ],
  },
  answer: { selected_option_ids: [], answer_text: null, answered_at: null },
  result: null,
}

const written: AttemptQuestion = {
  position: 1,
  question: { id: 12, type: 'short_answer', category: 'concept', difficulty: 2, stem: 'What is a pivot table?', code_language: null, starter_code: null, options: [] },
  answer: { selected_option_ids: [], answer_text: null, answered_at: null },
  result: null,
}

const attempt = (over: Partial<QuizAttemptDetail> = {}): QuizAttemptDetail => ({
  id: 7,
  quiz_id: null,
  title: 'Quick quiz',
  scope: { type: 'learning_path', id: 1, title: 'Laravel Fundamentals' },
  mode: 'practice',
  status: 'in_progress',
  timed_out: false,
  started_at: '2026-11-30T10:00:00Z',
  expires_at: null,
  submitted_at: null,
  question_count: 2,
  correct_count: null,
  score: null,
  max_score: null,
  percentage: null,
  server_now: new Date().toISOString(),
  answered_count: 0,
  questions: [choice, written],
  ...over,
})

const submitted = (): QuizAttemptDetail =>
  attempt({
    status: 'submitted',
    submitted_at: '2026-11-30T10:05:00Z',
    correct_count: 1,
    score: 1,
    max_score: 2,
    percentage: 50,
    questions: [
      {
        ...choice,
        question: { ...choice.question, options: [{ id: 101, body: '`with()`', explanation: 'One extra query.' }, { id: 102, body: '`all()`', explanation: null }] },
        answer: { selected_option_ids: [101], answer_text: null, answered_at: '2026-11-30T10:01:00Z' },
        result: { is_correct: true, score: 1, graded_by: 'auto', ai_feedback: null, correct_option_ids: [101], expected_answer: null, explanation: 'Eager loading.', references: [] },
      },
      {
        ...written,
        answer: { selected_option_ids: [], answer_text: 'A join table', answered_at: '2026-11-30T10:02:00Z' },
        result: { is_correct: null, score: null, graded_by: null, ai_feedback: null, correct_option_ids: [], expected_answer: 'The table that links two models', explanation: null, references: [] },
      },
    ],
  })

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 100, total: data.length } })

beforeEach(() => {
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    http.get('/api/v1/quizzes', () => HttpResponse.json({ data: [] })),
  )
})

describe('QuizzesPage', () => {
  it('starts a quick quiz on a whole path', async () => {
    let sent: unknown
    server.use(
      http.get('/api/v1/learning-paths', () =>
        HttpResponse.json(paginated([{ id: 1, title: 'Laravel Fundamentals', is_system: true, can_edit: false }])),
      ),
      http.get('/api/v1/learning-paths/1', () => HttpResponse.json({ data: { id: 1, title: 'Laravel Fundamentals', modules: [] } })),
      http.post('/api/v1/quiz-attempts', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: attempt() }, { status: 201 })
      }),
      http.get('/api/v1/quiz-attempts/7', () => HttpResponse.json({ data: attempt() })),
    )
    const { router } = renderApp('/quizzes')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Start quiz' }))
    expect(await screen.findByText('Choose what to quiz yourself on.')).toBeInTheDocument()

    await user.selectOptions(await screen.findByLabelText('Learning path'), 'Laravel Fundamentals')
    await user.click(screen.getByRole('button', { name: 'Start quiz' }))

    // the attempt page is a lazy chunk (with the code highlighter); the location changes once it has loaded
    await expect.poll(() => router.state.location.pathname, { timeout: 5000 }).toBe('/quizzes/attempts/7')
    expect(sent).toEqual({
      scope_type: 'learning_path',
      scope_id: 1,
      mode: 'practice',
      question_count: 10,
      time_limit_seconds: null,
      difficulty_min: null,
      difficulty_max: null,
      types: null,
    })
  })
})

describe('Quiz player', () => {
  it('autosaves answers and submits after confirmation', async () => {
    const saved: Record<string, unknown>[] = []
    let current = attempt()
    server.use(
      http.get('/api/v1/quiz-attempts/7', () => HttpResponse.json({ data: current })),
      http.put('/api/v1/quiz-attempts/7/answers/:questionId', async ({ request, params }) => {
        const body = (await request.json()) as Record<string, unknown>
        saved.push({ question: Number(params.questionId), ...body })
        return HttpResponse.json({ data: { question_id: Number(params.questionId), selected_option_ids: [], answer_text: null, answered_at: null } })
      }),
      http.post('/api/v1/quiz-attempts/7/submit', () => {
        current = submitted()
        return HttpResponse.json({ data: current })
      }),
    )
    renderApp('/quizzes/attempts/7')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('radio', { name: 'with()' }))
    expect(screen.getByRole('button', { name: 'Question 1, answered' })).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Next →' }))
    await user.type(screen.getByLabelText('Your answer'), 'A join table')
    await user.click(screen.getByRole('button', { name: 'Finish' }))

    const dialog = await screen.findByRole('dialog', { name: 'Submit the quiz?' })
    expect(dialog).toHaveTextContent('All questions are answered')
    await user.click(within(dialog).getByRole('button', { name: 'Submit' }))

    expect(await screen.findByLabelText('Score')).toHaveTextContent('50%')
    expect(saved).toContainEqual({ question: 11, selected_option_ids: [101] })
    expect(saved).toContainEqual({ question: 12, answer_text: 'A join table' })
  })

  it('submits by itself when the time is up', async () => {
    let submittedCount = 0
    const now = Date.now()
    server.use(
      http.get('/api/v1/quiz-attempts/7', () =>
        HttpResponse.json({ data: attempt({ mode: 'assessment', server_now: new Date(now).toISOString(), expires_at: new Date(now - 1000).toISOString() }) }),
      ),
      http.post('/api/v1/quiz-attempts/7/submit', () => {
        submittedCount++
        return HttpResponse.json({ data: { ...submitted(), timed_out: true } })
      }),
    )
    renderApp('/quizzes/attempts/7')

    expect(await screen.findByLabelText('Score')).toHaveTextContent('50%')
    expect(screen.getByText(/time ran out/)).toBeInTheDocument()
    expect(submittedCount).toBe(1)
  })
})

describe('Quiz results', () => {
  it('shows the right answers and lets you grade a written answer', async () => {
    let grade: unknown
    server.use(
      http.get('/api/v1/quiz-attempts/7', () => HttpResponse.json({ data: submitted() })),
      http.post('/api/v1/quiz-attempts/7/answers/12/self-grade', async ({ request }) => {
        grade = await request.json()
        const graded = submitted()
        graded.status = 'graded'
        graded.score = 2
        graded.percentage = 100
        graded.questions[1].result = { ...graded.questions[1].result!, score: 1, is_correct: true, graded_by: 'self' }
        return HttpResponse.json({ data: graded })
      }),
    )
    renderApp('/quizzes/attempts/7')
    const user = userEvent.setup()

    expect(await screen.findByText('Correct')).toBeInTheDocument()
    expect(screen.getByText('correct answer, your choice')).toBeInTheDocument()
    expect(screen.getByText('One extra query.')).toBeInTheDocument()
    expect(screen.getByText('The table that links two models')).toBeInTheDocument()
    expect(screen.getByText(/grade it below to finish/)).toBeInTheDocument()

    await user.click(within(screen.getByRole('group', { name: 'Grade your answer to question 2' })).getByRole('button', { name: 'Right' }))

    expect(await screen.findByLabelText('Score')).toHaveTextContent('100%')
    expect(grade).toEqual({ score: 1 })
  })
})
