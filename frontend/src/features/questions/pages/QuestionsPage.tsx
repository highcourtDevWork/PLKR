import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Button } from '@/components/ui/Button'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { usePaths } from '@/features/learning-paths/hooks/useLearningPaths'
import { useTags } from '@/features/notes/hooks/useNotes'
import { useDebouncedValue } from '@/hooks/useDebouncedValue'
import { QuestionList } from '../components/QuestionList'
import { useQuestions } from '../hooks/useQuestions'
import { DIFFICULTIES, QUESTION_CATEGORIES, QUESTION_TYPES, type QuestionCategory, type QuestionFilters, type QuestionType } from '../types'

const selectClass = 'rounded-md border-0 bg-white py-2 text-sm ring-1 ring-slate-300 ring-inset dark:bg-slate-900 dark:ring-slate-700'

/** The question bank: own and built-in questions. Filters live in the URL. */
export default function QuestionsPage() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [search, setSearch] = useState(params.get('q') ?? '')
  const q = useDebouncedValue(search.trim())
  const { data: paths = [] } = usePaths()
  const { data: tags = [] } = useTags()

  const filters: QuestionFilters = {
    q: params.get('q') || undefined,
    learning_path_id: Number(params.get('path')) || undefined,
    type: (params.get('type') as QuestionType | null) || undefined,
    category: (params.get('category') as QuestionCategory | null) || undefined,
    difficulty: Number(params.get('difficulty')) || undefined,
    owner: (params.get('owner') as 'mine' | 'system' | null) || undefined,
    tag_id: Number(params.get('tag')) || undefined,
    page: Number(params.get('page')) || undefined,
  }
  const { data, isPending, isError, error, refetch, isPlaceholderData } = useQuestions(filters)
  // AI-generated questions waiting for approval (the review queue).
  const awaitingReview = useQuestions({ status: 'pending_review' }).data?.meta.total ?? 0

  const update = (changes: Record<string, string | undefined>) =>
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        for (const [key, value] of Object.entries(changes)) {
          if (value) next.set(key, value)
          else next.delete(key)
        }
        if (!('page' in changes)) next.delete('page')
        return next
      },
      { replace: true },
    )

  // Push the debounced search text into the URL. The equality check stops the loop once the URL has caught up.
  const urlQ = params.get('q') ?? ''
  useEffect(() => {
    if (q === urlQ) return
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        if (q) next.set('q', q)
        else next.delete('q')
        next.delete('page')
        return next
      },
      { replace: true },
    )
  }, [q, urlQ, setParams])

  const select = (label: string, key: string, value: string | number | undefined, options: { value: string | number; label: string }[], all: string) => (
    <select aria-label={label} value={value ?? ''} onChange={(e) => update({ [key]: e.target.value || undefined })} className={selectClass}>
      <option value="">{all}</option>
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  )

  const filtered = Object.entries(filters).some(([k, v]) => k !== 'page' && v !== undefined)
  const meta = data?.meta

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">Questions</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">Your question bank and the built-in questions, for quizzes and interview practice.</p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          {awaitingReview > 0 && (
            <Link
              to="/questions/review"
              className="rounded-md px-3 py-2 text-sm font-medium text-amber-800 ring-1 ring-amber-300 hover:bg-amber-50 dark:text-amber-300 dark:ring-amber-800 dark:hover:bg-amber-950"
            >
              ✦ {awaitingReview} awaiting review
            </Link>
          )}
          <Button onClick={() => navigate('/questions/new')}>+ New question</Button>
        </div>
      </header>

      <div className="flex flex-wrap gap-3">
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search question text…"
          aria-label="Search questions"
          className={`${selectClass} min-w-56 flex-1 px-3`}
        />
        {select('Learning path', 'path', filters.learning_path_id, paths.map((p) => ({ value: p.id, label: p.title })), 'All paths')}
        {select('Answer format', 'type', filters.type, QUESTION_TYPES, 'All formats')}
        {select('Category', 'category', filters.category, QUESTION_CATEGORIES, 'All categories')}
        {select('Difficulty', 'difficulty', filters.difficulty, DIFFICULTIES, 'Any difficulty')}
        {select('Owner', 'owner', filters.owner, [{ value: 'mine', label: 'Mine' }, { value: 'system', label: 'Built-in' }], 'Mine and built-in')}
        {tags.length > 0 && select('Tag', 'tag', filters.tag_id, tags.map((t) => ({ value: t.id, label: `#${t.name}` })), 'All tags')}
      </div>

      {isPending ? (
        <div className="space-y-2" aria-busy="true">
          {[0, 1, 2].map((i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        filtered ? (
          <EmptyState title="No matching questions" description="Try other words or clear the filters." />
        ) : (
          <EmptyState
            title="No questions yet"
            description="Write questions to test yourself: multiple choice, short answers, coding and more."
            action={<Button onClick={() => navigate('/questions/new')}>Write your first question</Button>}
          />
        )
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <QuestionList questions={data.data} />
          {meta && meta.last_page > 1 && (
            <nav className="flex items-center justify-between text-sm" aria-label="Pagination">
              <Button variant="secondary" disabled={meta.current_page <= 1} onClick={() => update({ page: String(meta.current_page - 1) })}>
                ← Previous
              </Button>
              <span className="text-slate-500">
                Page {meta.current_page} of {meta.last_page} · {meta.total} questions
              </span>
              <Button variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => update({ page: String(meta.current_page + 1) })}>
                Next →
              </Button>
            </nav>
          )}
        </div>
      )}
    </div>
  )
}
