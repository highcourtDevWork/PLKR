import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { TopicDetail } from '@/features/learning-paths/types'
import { renderApp } from '@/test/render'
import { aiUsage, server, testUser } from '@/test/server'
import { cleanTraceback } from './runners/traceback'
import type { CodeSolution, Diagram } from './types'

// jsdom can't run CodeMirror, Mermaid or workers: stand-ins keep the tests on the tabs' behaviour.
vi.mock('./components/CodeEditor', () => ({
  default: ({ value, onChange }: { value: string; onChange: (v: string) => void }) => (
    <textarea aria-label="Code editor" value={value} onChange={(e) => onChange(e.target.value)} />
  ),
}))
vi.mock('mermaid', () => ({
  default: {
    initialize: vi.fn(),
    parse: vi.fn(async (text: string) => {
      if (text.includes('oops')) throw new Error('Parse error on line 2')
      return true
    }),
    render: vi.fn(async (_id: string, text: string) => ({ svg: `<svg><text>${text.split('\n')[0]}</text></svg>` })),
  },
}))
const runCode = vi.fn(async (_language: string, _code: string, { onOutput }: { onOutput: (l: { stream: string; text: string }) => void }) => {
  onOutput({ stream: 'stdout', text: '[0,1]' })
  onOutput({ stream: 'stderr', text: 'a warning' })
  return { status: 'ok', ms: 3 }
})
vi.mock('./runners/runCode', () => ({ runCode: (...args: Parameters<typeof runCode>) => runCode(...args), TIME_LIMIT_MS: { javascript: 5000, python: 10000 } }))

const detail: TopicDetail = {
  id: 100,
  module_id: 10,
  parent_id: null,
  title: 'Two pointers',
  summary: 'Pairs in sorted arrays.',
  level: 'beginner',
  estimated_minutes: 30,
  position: 0,
  progress: { status: 'not_started', mastery: 0, last_studied_at: null, completed_at: null },
  subtopics: [],
  resources_count: 0,
  notes_count: 0,
  questions_count: 0,
  flashcards_count: 0,
  diagrams_count: 0,
  code_solutions_count: 0,
  breadcrumb: { learning_path: { id: 1, title: 'DSA' }, module: { id: 10, title: 'Arrays' }, parent: null },
  is_system: false,
  can_edit: true,
}

const diagram = (over: Partial<Diagram> = {}): Diagram => ({
  id: 5,
  topic_id: 100,
  title: 'Pointer moves',
  source: 'flowchart LR\n  A --> B',
  created_at: '2026-12-14T10:00:00Z',
  updated_at: '2026-12-14T10:00:00Z',
  ...over,
})

const solution = (over: Partial<CodeSolution> = {}): CodeSolution => ({
  id: 7,
  topic_id: 100,
  title: 'Two sum',
  language: 'javascript',
  code: 'console.log([0, 1])',
  review: null,
  reviewed_at: null,
  created_at: '2026-12-14T10:00:00Z',
  updated_at: '2026-12-14T10:00:00Z',
  ...over,
})

beforeEach(() => {
  localStorage.clear()
  runCode.mockClear()
  server.use(
    http.get('/api/v1/me', () => HttpResponse.json({ data: testUser })),
    http.get('/api/v1/topics/100', () => HttpResponse.json({ data: detail })),
    http.get('/api/v1/learning-paths/1', () => HttpResponse.json({ message: 'Not found.' }, { status: 404 })),
  )
})

describe('Diagram tab', () => {
  it('starts a diagram, previews it and saves it', async () => {
    let sent: unknown
    server.use(
      http.get('/api/v1/topics/100/diagrams', () => HttpResponse.json({ data: [] })),
      http.post('/api/v1/topics/100/diagrams', async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: diagram({ title: 'Two pointers diagram' }) }, { status: 201 })
      }),
    )
    renderApp('/topics/100?tab=diagram')
    const user = userEvent.setup()

    const source = await screen.findByLabelText('Mermaid', {}, { timeout: 5000 })
    expect(source).toHaveValue('flowchart LR\n  A["Browser"] --> B["Web server"]\n  B --> C["Application"]\n  C --> D[("Database")]\n')
    expect(await screen.findByTestId('diagram-preview')).toHaveTextContent('flowchart LR')

    await user.click(screen.getByRole('button', { name: 'Sequence' }))
    expect(await screen.findByText('Unsaved changes')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Save' }))

    await expect.poll(() => sent).toEqual({ title: 'Two pointers diagram', source: expect.stringMatching(/^sequenceDiagram/) })
  })

  it('shows Mermaid syntax errors', async () => {
    server.use(http.get('/api/v1/topics/100/diagrams', () => HttpResponse.json({ data: [diagram({ source: 'flowchart LR\n  oops' })] })))
    renderApp('/topics/100?tab=diagram')

    expect(await screen.findByRole('alert', {}, { timeout: 5000 })).toHaveTextContent('Parse error on line 2')
  })

  it('drafts a diagram with AI without saving it', async () => {
    let focus: unknown
    server.use(
      aiUsage(true),
      http.get('/api/v1/topics/100/diagrams', () => HttpResponse.json({ data: [diagram()] })),
      http.post('/api/v1/topics/100/diagrams/draft', async ({ request }) => {
        focus = await request.json()
        return HttpResponse.json({ data: { source: 'sequenceDiagram\n  L->>R: move', generation_id: 3 } })
      }),
    )
    renderApp('/topics/100?tab=diagram')
    const user = userEvent.setup()

    await user.type(await screen.findByLabelText('Focus for the AI draft', {}, { timeout: 5000 }), 'pointer moves')
    await user.click(screen.getByRole('button', { name: 'Draft diagram ✦' }))

    await expect.poll(() => (screen.getByLabelText('Mermaid') as HTMLTextAreaElement).value).toBe('sequenceDiagram\n  L->>R: move')
    expect(focus).toEqual({ focus: 'pointer moves' })
    expect(screen.getByText('Unsaved changes')).toBeInTheDocument()
  })
})

describe('Code tab', () => {
  it('runs JavaScript and shows the output', async () => {
    server.use(http.get('/api/v1/topics/100/code-solutions', () => HttpResponse.json({ data: [solution()] })))
    renderApp('/topics/100?tab=code')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: '▶ Run' }, { timeout: 5000 }))

    const output = await screen.findByLabelText('Output')
    expect(within(output).getByText('[0,1]')).toBeInTheDocument()
    expect(within(output).getByText('a warning')).toHaveClass('text-rose-700')
    expect(screen.getByRole('status')).toHaveTextContent('Finished in 3 ms')
    expect(runCode).toHaveBeenCalledWith('javascript', 'console.log([0, 1])', expect.anything())
  })

  it('saves a new solution and reviews it with AI', async () => {
    let created: unknown
    server.use(
      aiUsage(true),
      http.get('/api/v1/topics/100/code-solutions', () => HttpResponse.json({ data: created ? [solution({ id: 9, language: 'python', code: 'print(1)' })] : [] })),
      http.post('/api/v1/topics/100/code-solutions', async ({ request }) => {
        created = await request.json()
        return HttpResponse.json({ data: solution({ id: 9, language: 'python', code: 'print(1)' }) }, { status: 201 })
      }),
      http.post('/api/v1/code-solutions/9/review', () =>
        HttpResponse.json({ data: solution({ id: 9, language: 'python', review: '## Verdict\nCorrect.', reviewed_at: '2026-12-14T10:05:00Z', updated_at: '2026-12-14T10:05:00Z' }) }),
      ),
    )
    renderApp('/topics/100?tab=code')
    const user = userEvent.setup()

    await user.selectOptions(await screen.findByLabelText('Language', {}, { timeout: 5000 }), 'python')
    const editor = await screen.findByLabelText('Code editor')
    expect(editor).toHaveValue('def solve(nums):\n    return nums\n\n\nprint(solve([1, 2, 3]))\n') // the starter follows the language
    await user.clear(editor)
    await user.type(editor, 'print(1)')
    await user.click(screen.getByRole('button', { name: 'Review ✦' }))

    expect(await screen.findByRole('heading', { name: 'Verdict' })).toBeInTheDocument()
    expect(created).toEqual({ title: 'Untitled solution', language: 'python', code: 'print(1)' })
  })

  it('previews HTML in a sandboxed frame and explains languages that do not run', async () => {
    server.use(
      http.get('/api/v1/topics/100/code-solutions', () =>
        HttpResponse.json({ data: [solution({ id: 1, title: 'Page', language: 'html', code: '<h1>Hi</h1>' }), solution({ id: 2, title: 'PHP sum', language: 'php', code: '<?php echo 1;' })] }),
      ),
    )
    renderApp('/topics/100?tab=code')
    const user = userEvent.setup()

    const frame = await screen.findByTitle('Preview', {}, { timeout: 5000 })
    expect(frame).toHaveAttribute('sandbox', 'allow-scripts allow-modals')
    expect(frame).toHaveAttribute('srcdoc', '<h1>Hi</h1>')

    await user.selectOptions(screen.getByLabelText('Solution'), '2')
    expect(await screen.findByText(/isn't available yet/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: '▶ Run' })).toBeDisabled()
    expect(runCode).not.toHaveBeenCalled()
  })
})

describe('cleanTraceback', () => {
  it('keeps only the frames of the user code', () => {
    const raw =
      'Traceback (most recent call last):\n  File "/lib/python314.zip/_pyodide/_base.py", line 619, in eval_code_async\n    await CodeRunner(\n  File "<exec>", line 4, in <module>\n  File "<exec>", line 2, in f\nIndexError: list index out of range\n'
    expect(cleanTraceback(raw)).toBe('Traceback (most recent call last):\n  Line 4, in <module>\n  Line 2, in f\nIndexError: list index out of range')
  })
})
