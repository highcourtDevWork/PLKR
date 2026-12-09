import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Alert } from '@/components/ui/states'
import { Markdown } from '@/features/notes/components/Markdown'
import { TypeBadge } from '@/features/questions/components/badges'
import { CHOICE_TYPES } from '@/features/questions/types'
import { toApiError } from '@/lib/errors'
import { formatInterval } from '../format'
import { useReview } from '../hooks/useRevision'
import { RATINGS, type QueueItem, type Rating, type ReviewOutcome } from '../types'

type Phase = 'front' | 'back' | 'result'

/** Typing into a text field, select or editor must never trigger a shortcut. */
function isTextEntry(el: EventTarget | null): boolean {
  if (!(el instanceof HTMLElement)) return false
  if (el.isContentEditable || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) return true
  return el instanceof HTMLInputElement && el.type !== 'radio' && el.type !== 'checkbox'
}

const fence = (code: string, language: string | null) => (code.includes('```') ? code : '```' + (language ?? '') + '\n' + code + '\n```')

function Panel({ label, children }: { label: string; children: ReactNode }) {
  return (
    <section aria-label={label} className="space-y-2">
      <h3 className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{label}</h3>
      {children}
    </section>
  )
}

function Kbd({ children }: { children: ReactNode }) {
  return <kbd className="rounded bg-slate-100 px-1.5 font-sans text-[11px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">{children}</kbd>
}

interface ReviewItemProps {
  item: QueueItem
  /** Move on. `rating` is the applied rating, or null when the item was skipped. */
  onNext: (rating: Rating | null) => void
}

/**
 * One card of the review session: front → reveal → rate. Choice questions are answered first and graded by the
 * server when rated (a wrong answer is recorded as Again), then the result is shown before moving on.
 * Mount it with `key={schedule.id}` so every item starts fresh; `duration_ms` runs from mount to rating.
 */
export function ReviewItem({ item, onNext }: ReviewItemProps) {
  const review = useReview()
  const [startedAt] = useState(() => Date.now())
  const [phase, setPhase] = useState<Phase>('front')
  const [typed, setTyped] = useState('')
  const [selected, setSelected] = useState<number[]>([])
  const [hintShown, setHintShown] = useState(false)
  const [outcome, setOutcome] = useState<ReviewOutcome | null>(null)
  const [error, setError] = useState<{ message: string; skippable: boolean } | null>(null)
  const container = useRef<HTMLDivElement>(null)

  const { flashcard, question, projections } = item
  const isChoice = !!question && CHOICE_TYPES.includes(question.type)
  const multi = question?.type === 'multi_choice'
  // A correct choice answer keeps the submitted rating, a wrong one becomes Again; so only Hard/Good/Easy are offered.
  const ratings = isChoice ? RATINGS.filter((r) => r.value !== 1) : RATINGS
  const canReveal = !isChoice || selected.length > 0

  // Focus the card on every step so keyboard shortcuts work and no stale button keeps focus.
  useEffect(() => {
    container.current?.focus()
  }, [phase])

  const reveal = () => canReveal && setPhase('back')

  /** `withAnswer: false` rates without sending the chosen options ("Don't know"). */
  const rate = (rating: Rating, withAnswer = true) => {
    if (review.isPending) return
    setError(null)
    const answer = withAnswer && isChoice && selected.length > 0 ? selected : undefined
    review.mutate(
      { schedule_id: item.schedule.id, rating, duration_ms: Math.min(Date.now() - startedAt, 86_400_000), answer },
      {
        onSuccess: (result) => {
          if (isChoice) {
            setOutcome(result)
            setPhase('result')
          } else {
            onNext(result.rating)
          }
        },
        onError: (e) => {
          const err = toApiError(e)
          // 404: the item was deleted meanwhile; 409: it was suspended. Neither will succeed on retry.
          setError({ message: err.message, skippable: err.status === 404 || err.status === 409 })
        },
      },
    )
  }

  // Latest handler in a ref, so the listener is attached once.
  const onKey = useRef<(e: KeyboardEvent) => void>(() => {})
  useEffect(() => {
    onKey.current = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey || isTextEntry(e.target)) return
      const target = e.target instanceof HTMLElement ? e.target : null
      // Space and Enter keep their native meaning on buttons, and Space keeps toggling checkboxes and radios.
      if ((e.key === ' ' || e.key === 'Enter') && target?.closest('button')) return
      if (e.key === ' ' && target instanceof HTMLInputElement) return

      if (phase === 'front' && (e.key === ' ' || e.key === 'Enter')) {
        e.preventDefault()
        reveal()
      } else if (phase === 'back' && ['1', '2', '3', '4'].includes(e.key)) {
        const rating = Number(e.key) as Rating
        if (ratings.some((r) => r.value === rating)) {
          e.preventDefault()
          rate(rating)
        }
      } else if (phase === 'result' && (e.key === ' ' || e.key === 'Enter')) {
        e.preventDefault()
        onNext(outcome?.rating ?? null)
      }
    }
  })
  useEffect(() => {
    const listener = (e: KeyboardEvent) => onKey.current(e)
    document.addEventListener('keydown', listener)
    return () => document.removeEventListener('keydown', listener)
  }, [])

  const toggle = (id: number) => setSelected((s) => (multi ? (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]) : [id]))

  const result = outcome?.result

  return (
    <div
      ref={container}
      tabIndex={-1}
      className="space-y-6 rounded-xl bg-white p-6 border-[1.5px] border-slate-300 outline-none sm:p-8 dark:bg-slate-900 dark:border-slate-800"
    >
      <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
        {flashcard ? <Badge tone="indigo">Flashcard</Badge> : question && <TypeBadge type={question.type} />}
        {item.schedule.state === 'new' && <Badge tone="indigo">New</Badge>}
        {item.topic && <span>▤ {item.topic.title}</span>}
      </div>

      {/* Front */}
      {flashcard && (
        <div className="space-y-3">
          <Markdown>{flashcard.front}</Markdown>
          {flashcard.hint &&
            (hintShown || phase !== 'front' ? (
              <p className="text-sm text-slate-500 dark:text-slate-400">Hint: {flashcard.hint}</p>
            ) : (
              <button type="button" onClick={() => setHintShown(true)} className="text-sm text-indigo-600 hover:underline dark:text-indigo-400">
                Show hint
              </button>
            ))}
        </div>
      )}

      {question && (
        <div className="space-y-4">
          <Markdown>{question.stem}</Markdown>
          {question.starter_code && <Markdown>{fence(question.starter_code, question.code_language)}</Markdown>}

          {isChoice && (
            <fieldset className="space-y-2" disabled={phase === 'result' || review.isPending}>
              <legend className="mb-2 text-xs text-slate-500">{multi ? 'Choose every correct answer.' : 'Choose one answer.'}</legend>
              {question.options.map((o) => {
                const checked = selected.includes(o.id)
                const revealed = result?.options.find((r) => r.id === o.id)
                const tone = revealed?.is_correct
                  ? 'bg-emerald-50 ring-emerald-300 dark:bg-emerald-950/40 dark:ring-emerald-800'
                  : revealed && checked
                    ? 'bg-rose-50 ring-rose-300 dark:bg-rose-950/40 dark:ring-rose-800'
                    : checked
                      ? 'bg-indigo-50 ring-indigo-400 dark:bg-indigo-950/50 dark:ring-indigo-700'
                      : 'ring-slate-200 hover:bg-slate-50 dark:ring-slate-800 dark:hover:bg-slate-800/50'
                return (
                  <label key={o.id} className={`flex cursor-pointer items-start gap-3 rounded-md px-3 py-2 ring-1 ${tone}`}>
                    <input
                      type={multi ? 'checkbox' : 'radio'}
                      name={`review-${item.schedule.id}`}
                      checked={checked}
                      onChange={() => phase === 'front' && toggle(o.id)}
                      className="mt-1 size-4 accent-indigo-600"
                    />
                    <div className="min-w-0 flex-1">
                      <Markdown>{o.body}</Markdown>
                      {revealed?.explanation && <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{revealed.explanation}</p>}
                    </div>
                    {revealed && (
                      <span className="sr-only">{[revealed.is_correct && 'correct answer', checked && 'your choice'].filter(Boolean).join(', ')}</span>
                    )}
                  </label>
                )
              })}
            </fieldset>
          )}

          {!isChoice && phase === 'front' && (
            <div className="space-y-1.5">
              <label htmlFor={`typed-${item.schedule.id}`} className="block text-sm font-medium">
                Type your answer <span className="font-normal text-slate-500">(optional)</span>
              </label>
              <textarea
                id={`typed-${item.schedule.id}`}
                value={typed}
                onChange={(e) => setTyped(e.target.value)}
                rows={question.type === 'short_answer' ? 3 : 8}
                spellCheck={question.type !== 'coding'}
                className={`block w-full rounded-md border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700 ${
                  question.type === 'coding' ? 'font-mono' : ''
                }`}
              />
            </div>
          )}
        </div>
      )}

      {/* Back: flashcards and open questions. */}
      {phase !== 'front' && !isChoice && (
        <div className="space-y-5 border-t border-slate-200 pt-5 dark:border-slate-800">
          {flashcard && (
            <Panel label="Answer">
              <Markdown>{flashcard.back}</Markdown>
            </Panel>
          )}
          {question && (
            <>
              {typed.trim() && (
                <Panel label="Your answer">
                  <pre className={`rounded-md bg-slate-50 p-3 text-sm whitespace-pre-wrap dark:bg-slate-800/50 ${question.type === 'coding' ? 'font-mono' : 'font-sans'}`}>
                    {typed}
                  </pre>
                </Panel>
              )}
              <Panel label="Expected answer">
                {question.expected_answer ? (
                  <Markdown>{question.type === 'coding' ? fence(question.expected_answer, question.code_language) : question.expected_answer}</Markdown>
                ) : (
                  <p className="text-sm text-slate-500">No model answer was written for this question.</p>
                )}
              </Panel>
              {question.explanation && (
                <Panel label="Explanation">
                  <Markdown>{question.explanation}</Markdown>
                </Panel>
              )}
            </>
          )}
        </div>
      )}

      {/* Result of a choice question, revealed by the server. */}
      {phase === 'result' && outcome && result && (
        <div className="space-y-4 border-t border-slate-200 pt-5 dark:border-slate-800">
          <p className="text-sm font-semibold" role="status">
            {result.is_correct === true ? (
              <span className="text-emerald-700 dark:text-emerald-400">✓ Correct</span>
            ) : result.is_correct === false ? (
              <span className="text-rose-700 dark:text-rose-400">✗ Wrong answer</span>
            ) : (
              <span>The correct answer is highlighted.</span>
            )}
          </p>
          {outcome.forced_again && (
            <Alert>
              Recorded as <strong>Again</strong> because the answer was wrong. You'll see it again soon.
            </Alert>
          )}
          {result.explanation && (
            <Panel label="Explanation">
              <Markdown>{result.explanation}</Markdown>
            </Panel>
          )}
          {result.references.length > 0 && (
            <p className="text-sm">
              Read more:{' '}
              {result.references.map((r, i) => (
                <span key={r.url}>
                  {i > 0 && ' · '}
                  <a href={r.url} target="_blank" rel="noopener noreferrer" className="text-indigo-600 hover:underline dark:text-indigo-400">
                    {r.title}
                  </a>
                </span>
              ))}
            </p>
          )}
        </div>
      )}

      {error && (
        <div className="space-y-2">
          <Alert>{error.message}</Alert>
          {error.skippable && (
            <Button variant="secondary" onClick={() => onNext(null)}>
              Skip this item
            </Button>
          )}
        </div>
      )}

      {/* Actions */}
      <div className="border-t border-slate-200 pt-5 dark:border-slate-800">
        {phase === 'front' && (
          <div className="flex flex-wrap items-center gap-3">
            <Button onClick={reveal} disabled={!canReveal}>
              {isChoice ? 'Check' : 'Show answer'}
            </Button>
            {isChoice && (
              <Button variant="ghost" loading={review.isPending} onClick={() => rate(1, false)}>
                Don't know
              </Button>
            )}
            <span className="text-xs text-slate-500">
              {isChoice && !canReveal ? (
                'Choose an answer first.'
              ) : (
                <>
                  Press <Kbd>{isChoice ? 'Enter' : 'Space'}</Kbd> to {isChoice ? 'check' : 'reveal'}
                </>
              )}
            </span>
          </div>
        )}

        {phase === 'back' && (
          <div className="space-y-2">
            <p className="text-sm text-slate-600 dark:text-slate-300">
              {isChoice ? 'How sure were you? Your answer is checked when you rate.' : 'How well did you remember it?'}
            </p>
            <div className={`grid gap-2 ${isChoice ? 'grid-cols-3' : 'grid-cols-2 sm:grid-cols-4'}`} role="group" aria-label="Rate your recall">
              {ratings.map((r) => {
                const interval = formatInterval(projections.find((p) => p.rating === r.value)?.interval_seconds ?? 0)
                return (
                  <button
                    key={r.value}
                    type="button"
                    disabled={review.isPending}
                    onClick={() => rate(r.value)}
                    aria-label={`${r.label}, next in ${interval}`}
                    className={`flex flex-col items-center gap-0.5 rounded-md px-3 py-2.5 text-sm font-semibold ring-1 transition disabled:opacity-60 ${
                      r.value === 1
                        ? 'text-rose-700 ring-rose-300 hover:bg-rose-50 dark:text-rose-300 dark:ring-rose-900 dark:hover:bg-rose-950/50'
                        : r.value === 2
                          ? 'text-amber-800 ring-amber-300 hover:bg-amber-50 dark:text-amber-300 dark:ring-amber-900 dark:hover:bg-amber-950/50'
                          : r.value === 3
                            ? 'text-emerald-700 ring-emerald-300 hover:bg-emerald-50 dark:text-emerald-300 dark:ring-emerald-900 dark:hover:bg-emerald-950/50'
                            : 'text-indigo-700 ring-indigo-300 hover:bg-indigo-50 dark:text-indigo-300 dark:ring-indigo-900 dark:hover:bg-indigo-950/50'
                    }`}
                  >
                    <span>{r.label}</span>
                    <span className="text-xs font-normal text-slate-500 dark:text-slate-400">
                      {interval} · <Kbd>{r.value}</Kbd>
                    </span>
                  </button>
                )
              })}
            </div>
          </div>
        )}

        {phase === 'result' && (
          <div className="flex items-center gap-3">
            <Button onClick={() => onNext(outcome?.rating ?? null)}>Next</Button>
            <span className="text-xs text-slate-500">
              or press <Kbd>Enter</Kbd>
            </span>
          </div>
        )}
      </div>
    </div>
  )
}
