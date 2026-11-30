import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import { renderApp } from '@/test/render'
import { server, testUser } from '@/test/server'
import type { Question } from './types'

const question = (over: Partial<Question> = {}): Question => ({
  id: 5,
  topic_id: 100,
  topic: { id: 100, title: 'Eager loading and N+1' },
  learning_path: { id: 1, title: 'Laravel Fundamentals' },
  type: 'single_choice',
  category: 'concept',
  difficulty: 2,
  stem: 'Which method **eager-loads** a relationship?',
  expected_answer: null,
  explanation: 'It loads the relation in one extra query.',
  references: [{ title: 'Eager Loading', url: 'https://laravel.com/docs/eloquent-relationships#eager-loading' }],
  code_language: null,
  starter_code: null,
  status: 'approved',
  source: 'seed',
  ai_generation_id: null,
  is_system: true,
  can_edit: false,
  options: [
    { id: 1, body: '`with()`', is_correct: true, explanation: null, position: 0 },
    { id: 2, body: '`all()`', is_correct: false, explanation: null, position: 1 },
  ],
  tags: [],
  created_at: '2026-11-30T10:00:00Z',
  updated_at: '2026-11-30T10:00:00Z',
  ...over,
})

const topic = {
  id: 100, module_id: 10, parent_id: null, title: 'Eager loading and N+1', summary: null, level: 'beginner', estimated_minutes: null,
  position: 0, progress: { status: 'not_started', mastery: 0, last_studied_at: null, completed_at: null }, subtopics: [],
  resources_count: 0, notes_count: 0, questions_count: 1, is_system: true, can_edit: false,
  breadcrumb: { learning_path: { id: 1, title: 'Laravel Fundamentals' }, module: { id: 10, title: 'Eloquent ORM' }, parent: null },
}

const paginated = <T,>(data: T[]) => ({ data, links: {}, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

beforeEach(() => {
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    http.get('/api/v1/tags', () => HttpResponse.json({ data: [] })),
    http.get('/api/v1/learning-paths', () => HttpResponse.json(paginated([]))),
    http.get('/api/v1/topics/100', () => HttpResponse.json({ data: topic })),
  )
})

describe('QuestionsPage', () => {
  it('lists questions and sends filters', async () => {
    const seen: URLSearchParams[] = []
    server.use(
      http.get('/api/v1/questions', ({ request }) => {
        seen.push(new URL(request.url).searchParams)
        return HttpResponse.json(paginated([{ ...question(), options: undefined, options_count: 2 }]))
      }),
    )
    renderApp('/questions')
    const user = userEvent.setup()

    const link = await screen.findByRole('link', { name: /eager-loads a relationship/ })
    expect(link).toHaveAttribute('href', '/questions/5')
    expect(within(link).getByText('Single choice')).toBeInTheDocument()
    expect(within(link).getByText('Built-in')).toBeInTheDocument()
    expect(within(link).getByLabelText('Difficulty 2 of 5')).toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText('Answer format'), 'coding')
    await expect.poll(() => seen.at(-1)?.get('filter[type]')).toBe('coding')
  })
})

describe('Question page', () => {
  it('shows built-in questions read-only with the answer', async () => {
    server.use(http.get('/api/v1/questions/5', () => HttpResponse.json({ data: question() })))
    renderApp('/questions/5')

    expect(await screen.findByText('Built-in · read-only', {}, { timeout: 5000 })).toBeInTheDocument()
    expect(screen.getByText('(correct)').closest('li')).toHaveTextContent('with()')
    expect(screen.getByRole('link', { name: 'Eager Loading' })).toHaveAttribute('rel', 'noopener noreferrer')
    expect(screen.queryByRole('button', { name: 'Save' })).not.toBeInTheDocument()
  })

  it('creates a single-choice question on a topic', async () => {
    let created: unknown
    server.use(
      http.post('/api/v1/questions', async ({ request }) => {
        created = await request.json()
        return HttpResponse.json({ data: question({ id: 9, is_system: false, can_edit: true }) }, { status: 201 })
      }),
      http.get('/api/v1/questions/9', () => HttpResponse.json({ data: question({ id: 9, is_system: false, can_edit: true }) })),
    )
    const { router } = renderApp('/questions/new?topic_id=100')
    const user = userEvent.setup()

    await user.type(await screen.findByLabelText('Question', {}, { timeout: 5000 }), 'What does with() do?')
    await user.type(screen.getByLabelText('Option 1'), 'Eager-loads')
    await user.type(screen.getByLabelText('Option 2'), 'Deletes')

    // client-side rule: exactly one correct option
    await user.click(screen.getByRole('button', { name: 'Create question' }))
    expect(await screen.findByText('Mark exactly 1 option as correct.')).toBeInTheDocument()

    await user.click(screen.getByLabelText('Option 1 is correct'))
    await user.click(screen.getByRole('button', { name: 'Create question' }))

    await expect.poll(() => router.state.location.pathname).toBe('/questions/9')
    expect(created).toMatchObject({
      topic_id: 100,
      type: 'single_choice',
      stem: 'What does with() do?',
      status: 'approved',
      options: [
        { body: 'Eager-loads', is_correct: true, explanation: null },
        { body: 'Deletes', is_correct: false, explanation: null },
      ],
    })
  })

  it('adapts the options to the answer format', async () => {
    renderApp('/questions/new?topic_id=100')
    const user = userEvent.setup()

    const format = await screen.findByLabelText('Answer format')
    await user.selectOptions(format, 'true_false')
    expect(screen.getByLabelText('Option 1')).toHaveValue('True')
    expect(screen.getByLabelText('Option 2')).toHaveValue('False')
    expect(screen.queryByRole('button', { name: '+ Add option' })).not.toBeInTheDocument()

    await user.selectOptions(format, 'short_answer')
    expect(screen.queryByLabelText('Option 1')).not.toBeInTheDocument()
    expect(screen.getByLabelText('Expected answer')).toBeInTheDocument()

    await user.selectOptions(format, 'coding')
    expect(screen.getByLabelText('Starter code')).toBeInTheDocument()
  })

  it('shows server validation errors', async () => {
    server.use(
      http.post('/api/v1/questions', () =>
        HttpResponse.json({ message: 'Invalid.', errors: { topic_id: ['The selected topic is invalid.'] } }, { status: 422 }),
      ),
    )
    renderApp('/questions/new?topic_id=100')
    const user = userEvent.setup()

    await user.type(await screen.findByLabelText('Question'), 'Q?')
    await user.type(screen.getByLabelText('Option 1'), 'a')
    await user.type(screen.getByLabelText('Option 2'), 'b')
    await user.click(screen.getByLabelText('Option 2 is correct'))
    await user.click(screen.getByRole('button', { name: 'Create question' }))

    expect(await screen.findByText('The selected topic is invalid.')).toBeInTheDocument()
  })
})
