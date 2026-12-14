import { lazy, Suspense, useCallback, useEffect, useRef, useState } from 'react'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, ErrorState } from '@/components/ui/states'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { Markdown } from '@/features/notes/components/Markdown'
import { toApiError } from '@/lib/errors'
import { useCreateSolution, useDeleteSolution, useReviewSolution, useSolutions, useUpdateSolution } from '../hooks/useWorkspace'
import { runCode, TIME_LIMIT_MS, type OutputLine, type RunResult, type RunnableLanguage } from '../runners/runCode'
import { LANGUAGES, languageInfo, LIMITS, type CodeLanguage, type CodeSolution } from '../types'

const CodeEditor = lazy(() => import('./CodeEditor'))

type Selection = number | 'new'
interface Draft {
  title: string
  language: CodeLanguage
  code: string
}
type RunState = { phase: 'idle' } | { phase: 'loading' | 'running' } | ({ phase: 'done' } & RunResult)

const LAST_LANGUAGE_KEY = 'learnos-code-language'
const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })
const fieldClass =
  'rounded-lg border-[1.5px] border-slate-900 bg-white px-3 py-1.5 text-sm focus:shadow-hard-sm focus:outline-none dark:border-black dark:bg-slate-900'

function newDraft(): Draft {
  const saved = localStorage.getItem(LAST_LANGUAGE_KEY) as CodeLanguage | null
  const language = LANGUAGES.some((l) => l.value === saved) ? (saved as CodeLanguage) : 'javascript'
  return { title: 'Untitled solution', language, code: languageInfo(language).starter }
}

function RunStatus({ state, language }: { state: RunState; language: CodeLanguage }) {
  if (state.phase === 'loading') return <span>Loading Python… (the first run downloads about 10 MB)</span>
  if (state.phase === 'running') return <span>Running…</span>
  if (state.phase !== 'done') return null
  const limit = TIME_LIMIT_MS[language as RunnableLanguage] / 1000
  const text = {
    ok: `Finished in ${state.ms} ms`,
    error: `Stopped with an error after ${state.ms} ms`,
    timeout: `Stopped: over the ${limit} s time limit (an infinite loop?)`,
    stopped: 'Stopped',
  }[state.status]
  return <span className={state.status === 'ok' ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400'}>{text}</span>
}

/**
 * The Code tab, like an online "try it" editor: code on the left, the result on the right.
 * JavaScript and Python run in a browser worker with a time limit; HTML renders in a sandboxed frame.
 * Every language can be reviewed by the AI.
 */
export default function CodeTab({ topicId }: { topicId: number }) {
  const { data: solutions, isPending, isError, error, refetch } = useSolutions(topicId)
  if (isPending) return <div className="h-64 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  return <CodeWorkspace topicId={topicId} solutions={solutions} />
}

const draftOf = (solution?: CodeSolution): Draft => (solution ? { title: solution.title, language: solution.language, code: solution.code } : newDraft())
// HTML shows its result right away, like a "try it" page.
const previewOf = (draft: Draft) => (languageInfo(draft.language).run === 'preview' ? { doc: draft.code, key: 1 } : null)

/** Opens the most recent solution, or a new one when there is none. */
function CodeWorkspace({ topicId, solutions }: { topicId: number; solutions: CodeSolution[] }) {
  const create = useCreateSolution(topicId)
  const update = useUpdateSolution(topicId)
  const remove = useDeleteSolution(topicId)
  const review = useReviewSolution(topicId)

  const [selected, setSelected] = useState<Selection>(() => solutions[0]?.id ?? 'new')
  const [draft, setDraft] = useState<Draft>(() => draftOf(solutions[0]))
  const [dirty, setDirty] = useState(false)
  const [pending, setPending] = useState<Selection | null>(null)
  const [deleting, setDeleting] = useState(false)

  const [output, setOutput] = useState<OutputLine[]>([])
  const [run, setRun] = useState<RunState>({ phase: 'idle' })
  const [preview, setPreview] = useState<{ doc: string; key: number } | null>(() => previewOf(draftOf(solutions[0])))
  const abort = useRef<AbortController | null>(null)

  const current = typeof selected === 'number' ? solutions.find((s) => s.id === selected) : undefined
  const info = languageInfo(draft.language)

  const resetResult = (next: Draft) => {
    abort.current?.abort()
    setOutput([])
    setRun({ phase: 'idle' })
    setPreview(previewOf(next))
  }

  const open = (target: Selection, list: CodeSolution[] = solutions) => {
    const next = draftOf(target === 'new' ? undefined : list.find((s) => s.id === target))
    setSelected(target)
    setDraft(next)
    setDirty(false)
    resetResult(next)
  }

  useEffect(() => () => abort.current?.abort(), [])

  const edit = (patch: Partial<Draft>) => {
    setDraft((d) => ({ ...d, ...patch }))
    setDirty(true)
  }
  const switchTo = (target: Selection) => (dirty ? setPending(target) : open(target))

  const changeLanguage = (language: CodeLanguage) => {
    localStorage.setItem(LAST_LANGUAGE_KEY, language)
    // Untouched starter code follows the language; written code is kept.
    const untouched = draft.code.trim() === languageInfo(draft.language).starter.trim() || draft.code.trim() === ''
    const next = { ...draft, language, code: untouched ? languageInfo(language).starter : draft.code }
    edit(next)
    resetResult(next)
  }

  const runNow = useCallback(async () => {
    if (info.run === 'none') return
    if (info.run === 'preview') {
      setPreview((p) => ({ doc: draft.code, key: (p?.key ?? 0) + 1 }))
      setRun({ phase: 'idle' })
      return
    }
    abort.current?.abort()
    const controller = new AbortController()
    abort.current = controller
    setOutput([])
    const result = await runCode(draft.language as RunnableLanguage, draft.code, {
      onOutput: (line) => setOutput((lines) => [...lines, line]),
      onPhase: (phase) => setRun({ phase }),
      signal: controller.signal,
    })
    if (abort.current === controller) setRun({ phase: 'done', ...result })
  }, [draft.code, draft.language, info.run])

  const save = useCallback(
    (then?: (solution: CodeSolution) => void) => {
      const input = { title: draft.title.trim(), language: draft.language, code: draft.code }
      const done = (solution: CodeSolution) => {
        setSelected(solution.id)
        setDirty(false)
        then?.(solution)
      }
      if (typeof selected === 'number') update.mutate({ id: selected, input }, { onSuccess: done })
      else create.mutate(input, { onSuccess: done })
    },
    [draft, selected, create, update],
  )

  // The review reads the saved code, so unsaved changes are saved first.
  const reviewNow = () => (dirty || typeof selected !== 'number' ? save((s) => review.mutate(s.id)) : review.mutate(selected))

  const failed = [create, update, remove, review].find((m) => m.isError)
  const failure = failed ? toApiError(failed.error) : null

  const tooLong = draft.code.length > LIMITS.code
  const canSave = draft.title.trim() !== '' && draft.code.trim() !== '' && !tooLong
  const running = run.phase === 'loading' || run.phase === 'running'
  const shownReview = review.data && review.data.id === selected ? review.data : current
  const reviewStale = shownReview?.reviewed_at && (dirty || new Date(shownReview.updated_at).getTime() - new Date(shownReview.reviewed_at).getTime() > 1000)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <label className="sr-only" htmlFor="solution-select">
          Solution
        </label>
        <select id="solution-select" className={fieldClass} value={selected} onChange={(e) => switchTo(e.target.value === 'new' ? 'new' : Number(e.target.value))}>
          {solutions.map((s) => (
            <option key={s.id} value={s.id}>
              {s.title}
            </option>
          ))}
          {selected === 'new' && <option value="new">New solution (unsaved)</option>}
        </select>
        <Button variant="secondary" onClick={() => switchTo('new')}>
          + New
        </Button>
        <label className="sr-only" htmlFor="solution-title">
          Title
        </label>
        <input id="solution-title" className={`${fieldClass} min-w-40 flex-1`} value={draft.title} maxLength={LIMITS.title} onChange={(e) => edit({ title: e.target.value })} placeholder="Title" />
        <label className="sr-only" htmlFor="solution-language">
          Language
        </label>
        <select id="solution-language" className={fieldClass} value={draft.language} onChange={(e) => changeLanguage(e.target.value as CodeLanguage)}>
          {LANGUAGES.map((l) => (
            <option key={l.value} value={l.value}>
              {l.label}
            </option>
          ))}
        </select>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <Button onClick={() => void runNow()} disabled={info.run === 'none' || running} title="Ctrl+Enter">
          ▶ Run
        </Button>
        {running && (
          <Button variant="secondary" onClick={() => abort.current?.abort()}>
            ■ Stop
          </Button>
        )}
        <Button variant="secondary" onClick={() => save()} disabled={!canSave || (!dirty && typeof selected === 'number')} loading={create.isPending || update.isPending} title="Ctrl+S">
          Save
        </Button>
        <AiButton variant="secondary" onClick={reviewNow} disabled={!canSave} loading={review.isPending}>
          Review ✦
        </AiButton>
        {typeof selected === 'number' && (
          <Button variant="ghost" onClick={() => setDeleting(true)}>
            Delete
          </Button>
        )}
        {dirty && <span className="text-xs font-semibold text-amber-700 dark:text-amber-400">Unsaved changes</span>}
        <span className="ml-auto hidden text-xs text-slate-500 sm:inline">Ctrl+Enter runs · Ctrl+S saves</span>
      </div>

      {failure && <Alert>{Object.values(failure.errors)[0]?.[0] ?? failure.message}</Alert>}

      <div className="grid gap-4 lg:grid-cols-2">
        <section aria-label="Code" className="flex h-[460px] flex-col overflow-hidden rounded-xl border-[1.5px] border-slate-900 bg-white dark:border-black dark:bg-slate-900">
          <header className="flex items-center justify-between border-b-[1.5px] border-slate-200 px-3 py-1.5 text-xs font-bold tracking-widest text-slate-500 uppercase dark:border-slate-800">
            <span>Code · {info.label}</span>
            <span className={`normal-case ${tooLong ? 'text-red-600' : ''}`}>{draft.code.length.toLocaleString()} chars</span>
          </header>
          <div className="min-h-0 flex-1">
            <Suspense fallback={<div className="h-full animate-pulse bg-slate-100 dark:bg-slate-800" />}>
              <CodeEditor value={draft.code} language={draft.language} onChange={(code) => edit({ code })} onRun={() => void runNow()} onSave={() => canSave && save()} />
            </Suspense>
          </div>
        </section>

        <section aria-label="Result" className="flex h-[460px] flex-col overflow-hidden rounded-xl border-[1.5px] border-slate-900 bg-white dark:border-black dark:bg-slate-900">
          <header className="flex items-center justify-between gap-2 border-b-[1.5px] border-slate-200 px-3 py-1.5 text-xs dark:border-slate-800">
            <span className="font-bold tracking-widest text-slate-500 uppercase">Result</span>
            <span className="truncate text-right" role="status">
              <RunStatus state={run} language={draft.language} />
            </span>
          </header>
          {info.run === 'preview' ? (
            preview && (
              // No allow-same-origin: the page can't read the app's cookies or call its API.
              <iframe key={preview.key} title="Preview" sandbox="allow-scripts allow-modals" srcDoc={preview.doc} className="min-h-0 w-full flex-1 bg-white" />
            )
          ) : info.run === 'none' ? (
            <div className="space-y-2 p-4 text-sm text-slate-600 dark:text-slate-300">
              <p>
                Running <strong>{info.label}</strong> in the browser isn't available{draft.language === 'php' ? ' yet' : ''}.
              </p>
              <p>Use <strong>Review ✦</strong> to have the AI check correctness, complexity and edge cases.</p>
            </div>
          ) : (
            <pre className="min-h-0 flex-1 overflow-auto p-3 font-mono text-[13px] leading-relaxed whitespace-pre-wrap" aria-label="Output">
              {output.length === 0 && run.phase === 'idle' && <span className="text-slate-400">Click ▶ Run (or press Ctrl+Enter) to see the output here.</span>}
              {output.length === 0 && run.phase === 'done' && run.status === 'ok' && <span className="text-slate-400">(no output)</span>}
              {output.map((line, i) => (
                <div key={i} className={line.stream === 'stderr' ? 'text-rose-700 dark:text-rose-400' : ''}>
                  {line.text}
                </div>
              ))}
            </pre>
          )}
        </section>
      </div>

      <section aria-label="AI review" className="rounded-xl border-[1.5px] border-violet-300 bg-violet-50 p-4 dark:border-violet-800 dark:bg-violet-950/40">
        <div className="mb-2 flex flex-wrap items-center gap-2">
          <h3 className="text-xs font-bold tracking-widest uppercase">✦ AI review</h3>
          {shownReview?.reviewed_at && <span className="text-xs text-slate-500">{dateFormat.format(new Date(shownReview.reviewed_at))}</span>}
          {reviewStale && <span className="text-xs font-semibold text-amber-700 dark:text-amber-400">The code changed since this review</span>}
        </div>
        {shownReview?.review ? (
          <Markdown>{shownReview.review}</Markdown>
        ) : (
          <p className="text-sm text-slate-600 dark:text-slate-300">
            Click <strong>Review ✦</strong> for feedback like an interviewer's: correctness, time and space complexity, edge cases and tips.
          </p>
        )}
        <AiOffHint className="mt-2" />
      </section>

      <ConfirmDialog
        open={pending !== null}
        title="Discard unsaved changes?"
        message="Your changes to this solution haven't been saved."
        confirmLabel="Discard"
        onClose={() => setPending(null)}
        onConfirm={() => {
          if (pending !== null) open(pending)
          setPending(null)
        }}
      />
      <ConfirmDialog
        open={deleting}
        title="Delete solution?"
        message={`“${draft.title}” and its review will be deleted.`}
        loading={remove.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() =>
          typeof selected === 'number' &&
          remove.mutate(selected, {
            onSuccess: () => {
              setDeleting(false)
              const rest = solutions.filter((s) => s.id !== selected)
              open(rest[0]?.id ?? 'new', rest)
            },
          })
        }
      />
    </div>
  )
}
