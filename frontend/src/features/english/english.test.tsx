import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import { renderApp } from '@/test/render'
import { aiUsage, server, testUser } from '@/test/server'
import type { PracticePrompt, PracticeSubmission, VocabularyWord } from './types'

const word = (over: Partial<VocabularyWord> = {}): VocabularyWord => ({
  id: 1,
  word: 'robust',
  part_of_speech: 'adjective',
  cefr_level: 'B2',
  domain: 'it',
  ipa: '/rəʊˈbʌst/',
  definition: 'Strong and able to handle problems.',
  example: 'We need a robust design.',
  status: 'new',
  ...over,
})

const prompt = (over: Partial<PracticePrompt> = {}): PracticePrompt => ({
  id: 7,
  kind: 'email',
  title: 'Ask for leave',
  level: 'beginner',
  body: 'Ask for **three days** of leave.',
  submissions_count: 0,
  ...over,
})

const submission = (over: Partial<PracticeSubmission> = {}): PracticeSubmission => ({
  id: 30,
  kind: 'email',
  prompt: prompt(),
  response_text: 'I want take leave from Monday.',
  is_spoken: false,
  score: null,
  feedback: null,
  evaluated_at: null,
  created_at: '2026-12-21T10:00:00Z',
  ...over,
})

const reviewed = submission({
  score: 75,
  feedback: {
    ratings: { grammar: 3, vocabulary: 4, clarity: 5, tone: 3 },
    summary: 'A clear request.',
    corrected_text: 'I would like to take leave from Monday.',
    corrections: [{ original: 'I want take', corrected: 'I would like to take', reason: 'Use "to" after "want".' }],
    strengths: ['Short'],
    improvements: ['Polite requests'],
  },
  evaluated_at: '2026-12-21T10:00:05Z',
})

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    aiUsage(true),
    http.get('/api/v1/learning-paths', () => HttpResponse.json(paginated([]))),
    http.get('/api/v1/practice-submissions', () => HttpResponse.json(paginated([]))),
    http.get('/api/v1/practice-prompts', () => HttpResponse.json({ data: [prompt({ id: 6, title: 'Say sorry', submissions_count: 2 }), prompt()] })),
  )
})

describe('EnglishPage', () => {
  it('shows today\'s words and adds one to revision', async () => {
    let status: VocabularyWord['status'] = 'new'
    server.use(
      http.get('/api/v1/english/daily-words', () => HttpResponse.json({ data: [word({ status })], meta: { date: '2026-12-21', remaining: 95 } })),
      http.patch('/api/v1/vocabulary/1/status', async ({ request }) => {
        status = ((await request.json()) as { status: 'learning' }).status
        return HttpResponse.json({ data: word({ status }) })
      }),
    )
    renderApp('/english')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Learn robust' }, { timeout: 5000 }))

    expect(await screen.findByText('In your revision')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Learn robust' })).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Work emails/ })).toHaveAttribute('href', '/english/practice/email')
  })

  it('says so when there are no new words', async () => {
    server.use(http.get('/api/v1/english/daily-words', () => HttpResponse.json({ data: [], meta: { date: '2026-12-21', remaining: 0 } })))
    renderApp('/english')
    expect(await screen.findByText('No new words today', {}, { timeout: 5000 })).toBeInTheDocument()
    expect(await screen.findByText('No practice yet')).toBeInTheDocument()
  })
})

describe('VocabularyPage', () => {
  it('sends the filters', async () => {
    const seen: string[] = []
    server.use(
      http.get('/api/v1/vocabulary', ({ request }) => {
        const params = new URL(request.url).searchParams
        seen.push(`${params.get('filter[domain]')}|${params.get('filter[status]')}`)
        return HttpResponse.json(paginated(params.get('filter[domain]') ? [] : [word()]))
      }),
    )
    renderApp('/english/vocabulary')
    const user = userEvent.setup()

    expect(await screen.findByRole('heading', { name: 'robust' }, { timeout: 5000 })).toBeInTheDocument()
    await user.selectOptions(screen.getByLabelText('Status'), 'unseen')
    await user.selectOptions(screen.getByLabelText('Area'), 'interview')

    expect(await screen.findByText('No matching words')).toBeInTheDocument()
    expect(seen.at(-1)).toBe('interview|unseen')
  })
})

describe('PracticePage', () => {
  it('suggests an exercise not done yet, saves the text and shows the feedback', async () => {
    let sent: unknown
    server.use(
      http.post('/api/v1/practice-submissions', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: submission() }, { status: 201 })
      }),
      http.post('/api/v1/practice-submissions/30/feedback', () => HttpResponse.json({ data: reviewed })),
      http.get('/api/v1/practice-submissions/30', () => HttpResponse.json({ data: reviewed })),
    )
    const { router } = renderApp('/english/practice/email')
    const user = userEvent.setup()

    expect(await screen.findByRole('heading', { name: 'Ask for leave' }, { timeout: 5000 })).toBeInTheDocument()
    const button = await screen.findByRole('button', { name: 'Get feedback ✦' })
    expect(button).toBeDisabled()
    await user.type(screen.getByLabelText('Your text'), 'I want take leave from Monday.')
    await user.click(button)

    await expect.poll(() => router.state.location.pathname).toBe('/english/submissions/30')
    expect(sent).toEqual({ practice_prompt_id: 7, kind: 'email', response_text: 'I want take leave from Monday.', is_spoken: false })
    expect(await screen.findByText('75/100')).toBeInTheDocument()
    expect(screen.getByText('I would like to take leave from Monday.')).toBeInTheDocument()
    expect(screen.getByText('Use "to" after "want".')).toBeInTheDocument()
  })

  it('keeps the text and offers feedback again when the AI fails', async () => {
    let calls = 0
    server.use(
      http.post('/api/v1/practice-submissions', () => HttpResponse.json({ data: submission({ prompt: null }) }, { status: 201 })),
      http.get('/api/v1/practice-submissions/30', () => HttpResponse.json({ data: submission({ prompt: null }) })),
      http.post('/api/v1/practice-submissions/30/feedback', () =>
        ++calls === 1 ? HttpResponse.json({ message: 'The AI returned invalid feedback.' }, { status: 502 }) : HttpResponse.json({ data: { ...reviewed, prompt: null } }),
      ),
    )
    renderApp('/english/practice/email')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'My own text' }, { timeout: 5000 }))
    await user.type(screen.getByLabelText('Your text'), 'I want take leave from Monday.')
    await user.click(await screen.findByRole('button', { name: 'Get feedback ✦' }))

    expect(await screen.findByText(/It has no feedback yet/)).toBeInTheDocument()
    expect(screen.getByText('I want take leave from Monday.')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Get feedback ✦' }))
    expect(await screen.findByText('A clear request.')).toBeInTheDocument()
  })

  it('still saves when AI is off', async () => {
    server.use(
      aiUsage(false),
      http.post('/api/v1/practice-submissions', () => HttpResponse.json({ data: submission() }, { status: 201 })),
      http.get('/api/v1/practice-submissions/30', () => HttpResponse.json({ data: submission() })),
    )
    const { router } = renderApp('/english/practice/email')
    const user = userEvent.setup()

    await user.type(await screen.findByLabelText('Your text', {}, { timeout: 5000 }), 'I want take leave from Monday.')
    await user.click(await screen.findByRole('button', { name: 'Save' }))

    await expect.poll(() => router.state.location.pathname).toBe('/english/submissions/30')
    const card = (await screen.findByRole('heading', { name: 'Feedback' })).closest('section')!
    expect(within(card).getByRole('button', { name: 'Get feedback ✦' })).toBeDisabled()
  })
})
