import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { delay, http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import type { TopicDetail } from '@/features/learning-paths/types'
import type { Question } from '@/features/questions/types'
import type { QuizAttemptDetail } from '@/features/quizzes/types'
import { renderApp } from '@/test/render'
import { aiUsage, server, testUser } from '@/test/server'
import type { AiConversation, AiGeneration, AiMessage } from './types'

const NOW = '2026-12-01T09:00:00Z'

const topic: TopicDetail = {
  id: 100,
  module_id: 10,
  parent_id: null,
  title: 'Queues',
  summary: 'Deferring slow work.',
  level: 'intermediate',
  estimated_minutes: null,
  position: 0,
  progress: { status: 'not_started', mastery: 0, last_studied_at: null, completed_at: null },
  subtopics: [],
  resources_count: 0,
  notes_count: 0,
  questions_count: 0,
  flashcards_count: 0,
  diagrams_count: 0,
  code_solutions_count: 0,
  breadcrumb: { learning_path: { id: 1, title: 'Laravel' }, module: { id: 10, title: 'Infrastructure' }, parent: null },
  is_system: true,
  can_edit: false,
}

const generation = (over: Partial<AiGeneration> = {}): AiGeneration => ({
  id: 41,
  kind: 'questions',
  status: 'queued',
  topic_id: 100,
  topic: { id: 100, title: 'Queues' },
  subject_type: null,
  subject_id: null,
  params: { count: 3, difficulty: 3, types: ['single_choice', 'short_answer'], prompt: 'generate_questions/v1' },
  output: null,
  error: null,
  provider: 'anthropic',
  model: 'claude-opus-5-5',
  input_tokens: 0,
  output_tokens: 0,
  created_at: NOW,
  completed_at: null,
  ...over,
})

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    http.get('/api/v1/topics/100', () => HttpResponse.json({ data: topic })),
  )
})

describe('AI availability', () => {
  it('disables the AI buttons and says why when no key is configured', async () => {
    renderApp('/topics/100')

    expect(await screen.findByText(/AI is off\. Set LEARNOS_AI_PROVIDER and its key/, {}, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Explain ✦' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Generate ✦' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Ask the assistant' })).toBeDisabled()
  })
})

describe('Explain', () => {
  it('renders the explanation as Markdown and saves it as a note', async () => {
    let explained: unknown
    let note: unknown
    server.use(
      aiUsage(true),
      http.post('/api/v1/ai/explain', async ({ request }) => {
        explained = await request.json()
        return HttpResponse.json({
          data: { explanation: '## How queues work\n\nA **worker** picks up jobs.', note: null, generation_id: 3, input_tokens: 200, output_tokens: 80 },
        })
      }),
      http.post('/api/v1/notes', async ({ request }) => {
        note = await request.json()
        return HttpResponse.json({ data: { id: 55 } }, { status: 201 })
      }),
    )
    renderApp('/topics/100')
    const user = userEvent.setup()

    const explain = await screen.findByRole('button', { name: 'Explain ✦' }, { timeout: 5000 })
    await expect.poll(() => explain.hasAttribute('disabled')).toBe(false)
    await user.click(explain)
    const dialog = screen.getByRole('dialog', { name: 'Explain “Queues”' })
    await user.click(within(dialog).getByRole('radio', { name: /Advanced/ }))
    await user.click(within(dialog).getByRole('button', { name: 'Explain' }))

    expect(await within(dialog).findByRole('heading', { name: 'How queues work' })).toBeInTheDocument()
    expect(within(dialog).getByText('worker').tagName).toBe('STRONG')
    expect(explained).toEqual({ topic_id: 100, level: 'advanced' })

    await user.click(within(dialog).getByRole('button', { name: 'Save as note' }))
    expect(await within(dialog).findByRole('link', { name: 'Open the note' })).toHaveAttribute('href', '/notes/55')
    expect(note).toEqual({
      title: 'Queues: explained (advanced)',
      kind: 'explanation',
      body: '## How queues work\n\nA **worker** picks up jobs.',
      topic_id: 100,
      tag_ids: [],
      is_pinned: false,
    })
  })
})

describe('Generate', () => {
  it('queues questions, polls until done and links to the review screen', async () => {
    let sent: unknown
    server.use(
      aiUsage(true),
      http.post('/api/v1/ai/generations', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: generation() }, { status: 202 })
      }),
      http.get('/api/v1/ai/generations/41', () =>
        HttpResponse.json({ data: generation({ status: 'succeeded', output: { question_ids: [501, 502, 503] }, completed_at: NOW }) }),
      ),
    )
    renderApp('/topics/100')
    const user = userEvent.setup()

    const generate = await screen.findByRole('button', { name: 'Generate ✦' }, { timeout: 5000 })
    await expect.poll(() => generate.hasAttribute('disabled')).toBe(false)
    await user.click(generate)
    const dialog = screen.getByRole('dialog', { name: 'Generate for “Queues”' })
    const count = within(dialog).getByLabelText('Number of questions')
    await user.clear(count)
    await user.type(count, '3')
    await user.click(within(dialog).getByRole('button', { name: 'Generate' }))

    expect(await screen.findByText('Queued')).toBeInTheDocument()
    expect(sent).toEqual({ kind: 'questions', topic_id: 100, params: { count: 3, difficulty: 3, types: ['single_choice', 'short_answer'] } })

    const link = await screen.findByRole('link', { name: 'Review 3 questions →' }, { timeout: 6000 })
    expect(link).toHaveAttribute('href', '/questions/review?generation=41')
    expect(screen.getByText('Done')).toBeInTheDocument()
  }, 15000)

  it('maps params errors onto the form fields', async () => {
    server.use(
      aiUsage(true),
      http.post('/api/v1/ai/generations', () =>
        HttpResponse.json({ message: 'Invalid.', errors: { 'params.types.0': ['The selected type is invalid.'] } }, { status: 422 }),
      ),
    )
    renderApp('/topics/100')
    const user = userEvent.setup()

    const generate = await screen.findByRole('button', { name: 'Generate ✦' }, { timeout: 5000 })
    await expect.poll(() => generate.hasAttribute('disabled')).toBe(false)
    await user.click(generate)
    const dialog = screen.getByRole('dialog', { name: 'Generate for “Queues”' })
    await user.click(within(dialog).getByRole('button', { name: 'Generate' }))

    expect(await within(dialog).findByText('The selected type is invalid.')).toBeInTheDocument()
  })

  it('applies the English text practice preset and submits focus', async () => {
    let sent: unknown
    server.use(
      aiUsage(true),
      http.post('/api/v1/ai/generations', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: generation() }, { status: 202 })
      }),
      http.get('/api/v1/ai/generations/41', () =>
        HttpResponse.json({ data: generation({ status: 'succeeded', output: { question_ids: [501] }, completed_at: NOW }) }),
      ),
    )
    renderApp('/topics/100')
    const user = userEvent.setup()

    const generate = await screen.findByRole('button', { name: 'Generate ✦' }, { timeout: 5000 })
    await expect.poll(() => generate.hasAttribute('disabled')).toBe(false)
    await user.click(generate)
    const dialog = screen.getByRole('dialog', { name: 'Generate for “Queues”' })
    await user.click(within(dialog).getByRole('button', { name: 'English text practice' }))
    await user.click(within(dialog).getByRole('button', { name: 'Generate' }))

    expect(await screen.findByText('Queued')).toBeInTheDocument()
    expect(sent).toEqual({
      kind: 'questions',
      topic_id: 100,
      params: {
        count: 5,
        difficulty: 3,
        types: ['short_answer', 'long_answer'],
        focus: 'English grammar, vocabulary usage, sentence rewriting, and professional writing',
      },
    })
  })
})

describe('Assistant', () => {
  const conversation = (messages: AiMessage[]): AiConversation => ({
    id: 7,
    purpose: 'tutor',
    title: messages.length ? 'What is a queue for?' : null,
    context_type: 'topic',
    context_id: 100,
    context: { type: 'topic', id: 100, title: 'Queues' },
    provider: 'anthropic',
    model: 'claude-opus-5-5',
    messages,
    created_at: NOW,
    updated_at: NOW,
  })
  const message = (id: number, role: AiMessage['role'], content: string): AiMessage => ({
    id,
    role,
    content,
    input_tokens: role === 'assistant' ? 300 : null,
    output_tokens: role === 'assistant' ? 40 : null,
    finish_reason: role === 'assistant' ? 'stop' : null,
    created_at: NOW,
  })

  it('sends a message, shows the reply as Markdown, and keeps the draft when the AI call fails', async () => {
    const stored: AiMessage[] = []
    let fail = false
    server.use(
      aiUsage(true),
      http.get('/api/v1/ai/conversations', () => {
        const { messages: _messages, ...summary } = conversation(stored)
        return HttpResponse.json(paginated([summary]))
      }),
      http.get('/api/v1/ai/conversations/7', () => HttpResponse.json({ data: conversation(stored) })),
      http.post('/api/v1/ai/conversations/7/messages', async ({ request }) => {
        const { content } = (await request.json()) as { content: string }
        await delay(150)
        if (fail) return HttpResponse.json({ message: 'AI request failed.' }, { status: 502 })
        const pair = [message(31, 'user', content), message(32, 'assistant', 'It defers **slow** work.')]
        stored.push(...pair)
        return HttpResponse.json({ data: { user_message: pair[0], assistant_message: pair[1] } }, { status: 201 })
      }),
    )
    renderApp('/assistant/7')
    const user = userEvent.setup()

    const composer = await screen.findByLabelText('Message', {}, { timeout: 5000 })
    await expect.poll(() => composer.hasAttribute('disabled')).toBe(false)
    expect(screen.getByRole('link', { name: '▤ Queues' })).toHaveAttribute('href', '/topics/100')

    await user.type(composer, 'What is a queue for?{Enter}')
    expect(await screen.findByText('The assistant is writing…')).toBeInTheDocument()
    expect(composer).toHaveValue('')

    expect(await screen.findByText('slow')).toHaveProperty('tagName', 'STRONG')
    expect(screen.queryByText('The assistant is writing…')).not.toBeInTheDocument()

    // Shift+Enter is a new line, not a send.
    fail = true
    await user.type(composer, 'Why not cron?{Shift>}{Enter}{/Shift}Explain.')
    expect(composer).toHaveValue('Why not cron?\nExplain.')
    await user.click(screen.getByRole('button', { name: 'Send' }))

    expect(await screen.findByText(/The AI request failed and nothing was saved/)).toBeInTheDocument()
    expect(composer).toHaveValue('Why not cron?\nExplain.')
    expect(stored).toHaveLength(2)
  })

  it('starts a conversation with the topic from a topic page', async () => {
    let created: unknown
    server.use(
      aiUsage(true),
      http.get('/api/v1/ai/conversations', () => HttpResponse.json(paginated([]))),
      http.post('/api/v1/ai/conversations', async ({ request }) => {
        created = await request.json()
        return HttpResponse.json({ data: conversation([]) }, { status: 201 })
      }),
      http.get('/api/v1/ai/conversations/7', () => HttpResponse.json({ data: conversation([]) })),
    )
    const { router } = renderApp('/assistant?topic_id=100')
    const user = userEvent.setup()

    const dialog = await screen.findByRole('dialog', { name: 'New conversation' }, { timeout: 5000 })
    expect(within(dialog).getByText('Queues')).toBeInTheDocument()
    await user.click(within(dialog).getByRole('radio', { name: /Tutor/ }))
    await user.click(within(dialog).getByRole('button', { name: 'Start' }))

    await expect.poll(() => router.state.location.pathname).toBe('/assistant/7')
    expect(created).toEqual({ purpose: 'tutor', context_type: 'topic', context_id: 100 })
  })
})

describe('Question review', () => {
  const question = (id: number, stem: string): Question => ({
    id,
    topic_id: 100,
    topic: { id: 100, title: 'Queues' },
    type: 'single_choice',
    category: 'concept',
    difficulty: 3,
    stem,
    expected_answer: null,
    explanation: 'Workers run jobs off the request cycle.',
    references: [],
    code_language: null,
    starter_code: null,
    status: 'pending_review',
    source: 'ai',
    ai_generation_id: 41,
    is_system: false,
    can_edit: true,
    options: [
      { id: id * 10, body: 'A worker', is_correct: true, explanation: null, position: 0 },
      { id: id * 10 + 1, body: 'The browser', is_correct: false, explanation: null, position: 1 },
    ],
    tags: [],
    created_at: NOW,
    updated_at: NOW,
  })

  it('rejects one question and approves the rest in bulk', async () => {
    let pending = [question(501, 'Who runs a queued job?'), question(502, 'Where are failed jobs kept?')]
    const reviews: { approve: number[]; reject: number[] }[] = []
    const seen: URLSearchParams[] = []
    server.use(
      http.get('/api/v1/questions', ({ request }) => {
        seen.push(new URL(request.url).searchParams)
        return HttpResponse.json(paginated(pending.map((q) => ({ ...q, options_count: 2 }))))
      }),
      http.post('/api/v1/questions/review', async ({ request }) => {
        const body = (await request.json()) as { approve: number[]; reject: number[] }
        reviews.push(body)
        pending = pending.filter((q) => !body.approve.includes(q.id) && !body.reject.includes(q.id))
        return HttpResponse.json({ data: { approved: body.approve, rejected: body.reject } })
      }),
    )
    renderApp('/questions/review?generation=41')
    const user = userEvent.setup()

    const first = await screen.findByRole('listitem', { name: 'Question 501' }, { timeout: 5000 })
    expect(await within(first).findByText('(correct)')).toBeInTheDocument()
    expect(within(first).getByText('Workers run jobs off the request cycle.')).toBeInTheDocument()
    expect(within(first).getByRole('link', { name: 'Edit' })).toHaveAttribute('href', '/questions/501')
    expect(seen[0].get('filter[status]')).toBe('pending_review')
    expect(seen[0].get('filter[ai_generation_id]')).toBe('41')
    expect(seen[0].get('include')).toBe('options')

    await user.click(within(first).getByRole('button', { name: 'Reject' }))
    await expect.poll(() => screen.queryByRole('listitem', { name: 'Question 501' })).toBeNull()

    await user.click(screen.getByRole('button', { name: 'Approve all' }))
    expect(await screen.findByText('Nothing to review')).toBeInTheDocument()
    expect(reviews).toEqual([
      { approve: [], reject: [501] },
      { approve: [502], reject: [] },
    ])
  })
})

describe('Quiz results AI grading', () => {
  const attempt = (graded: boolean): QuizAttemptDetail => ({
    id: 9,
    quiz_id: null,
    title: 'Quick quiz',
    scope: { type: 'topic', id: 100, title: 'Queues' },
    mode: 'practice',
    status: graded ? 'graded' : 'submitted',
    timed_out: false,
    started_at: NOW,
    expires_at: null,
    submitted_at: NOW,
    question_count: 1,
    correct_count: 0,
    score: graded ? 0.5 : 0,
    max_score: 1,
    percentage: graded ? 50 : 0,
    server_now: NOW,
    answered_count: 1,
    questions: [
      {
        position: 0,
        question: { id: 12, type: 'short_answer', category: 'concept', difficulty: 2, stem: 'Why use a queue?', code_language: null, starter_code: null, options: [] },
        answer: { selected_option_ids: [], answer_text: 'To be faster', answered_at: NOW },
        result: {
          is_correct: graded ? false : null,
          score: graded ? 0.5 : null,
          graded_by: graded ? 'ai' : null,
          ai_feedback: graded ? 'Partly: it moves **slow work** off the request.' : null,
          correct_option_ids: [],
          expected_answer: 'It defers slow work to a worker.',
          explanation: null,
          references: [],
        },
      },
    ],
  })

  it('grades written answers with AI and shows the feedback', async () => {
    let graded = false
    server.use(
      aiUsage(true),
      http.get('/api/v1/quiz-attempts/9', () => HttpResponse.json({ data: attempt(graded) })),
      http.post('/api/v1/quiz-attempts/9/ai-grade', () =>
        HttpResponse.json({ data: generation({ id: 90, kind: 'evaluation', topic_id: null, topic: null, subject_type: 'quiz_attempt', subject_id: 9, params: { prompt: 'evaluate_answers/v1' } }) }, { status: 202 }),
      ),
      http.get('/api/v1/ai/generations/90', () => {
        graded = true
        return HttpResponse.json({
          data: generation({ id: 90, kind: 'evaluation', status: 'succeeded', topic_id: null, topic: null, output: { attempt_id: 9, graded_answer_ids: [1] }, completed_at: NOW }),
        })
      }),
    )
    renderApp('/quizzes/attempts/9')
    const user = userEvent.setup()

    const button = await screen.findByRole('button', { name: 'Grade with AI ✦' }, { timeout: 5000 })
    await expect.poll(() => button.hasAttribute('disabled')).toBe(false)
    await user.click(button)

    const feedback = await screen.findByRole('region', { name: 'AI feedback on question 1' }, { timeout: 6000 })
    expect(within(feedback).getByText('slow work').tagName).toBe('STRONG')
    expect(screen.getByText('✦ Graded by AI')).toBeInTheDocument()
    expect(screen.getByText(/Graded\. The feedback is under each answer/)).toBeInTheDocument()
    // Self-grading still overrides.
    expect(screen.getByRole('button', { name: 'Right' })).toBeEnabled()
  }, 15000)

  it('shows why grading could not start', async () => {
    server.use(
      aiUsage(true),
      http.get('/api/v1/quiz-attempts/9', () => HttpResponse.json({ data: attempt(false) })),
      http.post('/api/v1/quiz-attempts/9/ai-grade', () => HttpResponse.json({ message: 'These answers are already being graded.' }, { status: 409 })),
    )
    renderApp('/quizzes/attempts/9')
    const user = userEvent.setup()

    const button = await screen.findByRole('button', { name: 'Grade with AI ✦' }, { timeout: 5000 })
    await expect.poll(() => button.hasAttribute('disabled')).toBe(false)
    await user.click(button)

    expect(await screen.findByText('These answers are already being graded.')).toBeInTheDocument()
  })
})
