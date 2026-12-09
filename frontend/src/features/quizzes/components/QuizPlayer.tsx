import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { Markdown } from '@/features/notes/components/Markdown'
import { CategoryBadge, Difficulty, TypeBadge } from '@/features/questions/components/badges'
import { toApiError } from '@/lib/errors'
import { quizKeys, useSaveAnswer, useSubmitAttempt } from '../hooks/useQuizzes'
import type { AttemptQuestion, QuizAttemptDetail } from '../types'

type Answer = AttemptQuestion['answer']
type SaveState = 'idle' | 'saving' | 'saved' | 'error'

const TEXT_SAVE_DELAY_MS = 800

const isAnswered = (a: Answer) => a.selected_option_ids.length > 0 || !!a.answer_text?.trim()

function formatRemaining(ms: number) {
  const total = Math.max(0, Math.ceil(ms / 1000))
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60
  return `${h ? `${h}:` : ''}${String(m).padStart(h ? 2 : 1, '0')}:${String(s).padStart(2, '0')}`
}

/**
 * Countdown to expires_at on the server's clock: the offset between server_now and the local clock is
 * measured once, so a wrong local clock doesn't change the remaining time. Calls onExpire once at zero.
 */
function Countdown({ expiresAt, serverNow, onExpire }: { expiresAt: string; serverNow: string; onExpire: () => void }) {
  const [offset] = useState(() => Date.parse(serverNow) - Date.now())
  const [now, setNow] = useState(() => Date.now())
  const expired = useRef(false)
  const remaining = Date.parse(expiresAt) - (now + offset)

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [])

  useEffect(() => {
    if (remaining <= 0 && !expired.current) {
      expired.current = true
      onExpire()
    }
  }, [remaining, onExpire])

  const low = remaining < 60_000
  return (
    <span
      role="timer"
      aria-label="Time left"
      className={`rounded-md px-2.5 py-1 font-mono text-sm font-semibold tabular-nums ${low ? 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-slate-100 dark:bg-slate-800'}`}
    >
      {formatRemaining(remaining)}
    </span>
  )
}

/**
 * Plays an in-progress attempt. Answers are kept locally and autosaved: choices at once, written answers
 * after a pause in typing. Everything pending is saved before submitting. A 409 (submitted elsewhere or
 * time up) reloads the attempt, which then shows the results.
 */
export function QuizPlayer({ attempt }: { attempt: QuizAttemptDetail }) {
  const queryClient = useQueryClient()
  const save = useSaveAnswer()
  const submit = useSubmitAttempt()
  const [index, setIndex] = useState(0)
  const [answers, setAnswers] = useState<Record<number, Answer>>(() =>
    Object.fromEntries(attempt.questions.map((q) => [q.question.id, q.answer])),
  )
  const [saveState, setSaveState] = useState<SaveState>('idle')
  const [error, setError] = useState<string | null>(null)
  const [confirming, setConfirming] = useState(false)
  const pendingText = useRef(new Map<number, ReturnType<typeof setTimeout>>())

  const current = attempt.questions[index]
  const answer = answers[current.question.id]
  const answeredCount = Object.values(answers).filter(isAnswered).length
  const unanswered = attempt.question_count - answeredCount

  const reload = () => queryClient.invalidateQueries({ queryKey: quizKeys.attempt(attempt.id) })

  const persist = async (questionId: number, input: { selected_option_ids?: number[]; answer_text?: string | null }) => {
    setSaveState('saving')
    try {
      await save.mutateAsync({ attemptId: attempt.id, questionId, input })
      setSaveState('saved')
    } catch (e) {
      const err = toApiError(e)
      if (err.status === 409) {
        await reload()
        return
      }
      setSaveState('error')
      setError(err.message)
    }
  }

  const choose = (optionId: number, multi: boolean) => {
    const selected = answer.selected_option_ids
    const next = multi ? (selected.includes(optionId) ? selected.filter((id) => id !== optionId) : [...selected, optionId]) : [optionId]
    setAnswers((a) => ({ ...a, [current.question.id]: { ...answer, selected_option_ids: next } }))
    void persist(current.question.id, { selected_option_ids: next })
  }

  const write = (text: string) => {
    const questionId = current.question.id
    setAnswers((a) => ({ ...a, [questionId]: { ...a[questionId], answer_text: text } }))
    clearTimeout(pendingText.current.get(questionId))
    pendingText.current.set(
      questionId,
      setTimeout(() => {
        pendingText.current.delete(questionId)
        void persist(questionId, { answer_text: text })
      }, TEXT_SAVE_DELAY_MS),
    )
  }

  /** Saves written answers that are still waiting for their typing pause. */
  const flush = async () => {
    const waiting = [...pendingText.current.keys()]
    waiting.forEach((id) => clearTimeout(pendingText.current.get(id)))
    pendingText.current.clear()
    await Promise.all(waiting.map((id) => persist(id, { answer_text: answers[id].answer_text })))
  }

  const finish = async () => {
    await flush()
    submit.mutate(attempt.id, {
      onError: (e) => (toApiError(e).status === 409 ? void reload() : setError(toApiError(e).message)),
    })
  }

  useEffect(() => {
    const timers = pendingText.current
    return () => timers.forEach((t) => clearTimeout(t))
  }, [])

  const { question } = current
  const multi = question.type === 'multi_choice'

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold tracking-tight">{attempt.title}</h1>
          <p className="text-sm text-slate-500 dark:text-slate-400">
            {answeredCount} of {attempt.question_count} answered
            <span className="ml-2 text-xs" role="status">
              {saveState === 'saving' ? 'Saving…' : saveState === 'saved' ? 'All changes saved' : saveState === 'error' ? 'Not saved' : ''}
            </span>
          </p>
        </div>
        <div className="flex items-center gap-3">
          {attempt.expires_at && <Countdown expiresAt={attempt.expires_at} serverNow={attempt.server_now} onExpire={() => void finish()} />}
          <Button onClick={() => setConfirming(true)} loading={submit.isPending}>
            Submit
          </Button>
        </div>
      </header>

      {error && <Alert>{error}</Alert>}

      <nav aria-label="Questions" className="flex flex-wrap gap-1.5">
        {attempt.questions.map((q, i) => {
          const done = isAnswered(answers[q.question.id])
          return (
            <button
              key={q.question.id}
              type="button"
              onClick={() => setIndex(i)}
              aria-current={i === index ? 'step' : undefined}
              aria-label={`Question ${i + 1}${done ? ', answered' : ''}`}
              className={`size-9 rounded-md text-sm font-medium ring-1 ${
                i === index
                  ? 'bg-indigo-600 text-white ring-indigo-600'
                  : done
                    ? 'bg-indigo-50 text-indigo-700 ring-indigo-200 dark:bg-indigo-950 dark:text-indigo-300 dark:ring-indigo-900'
                    : 'ring-slate-300 hover:bg-slate-50 dark:ring-slate-700 dark:hover:bg-slate-800'
              }`}
            >
              {i + 1}
            </button>
          )
        })}
      </nav>

      <section aria-labelledby="current-question" className="space-y-5 rounded-xl bg-white p-6 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
        <div className="flex flex-wrap items-center gap-2">
          <h2 id="current-question" className="text-sm font-semibold text-slate-500">
            Question {index + 1} of {attempt.question_count}
          </h2>
          <TypeBadge type={question.type} />
          <CategoryBadge category={question.category} />
          <Difficulty value={question.difficulty} />
        </div>
        <Markdown>{question.stem}</Markdown>
        {question.starter_code && <Markdown>{'```' + (question.code_language ?? '') + '\n' + question.starter_code + '\n```'}</Markdown>}

        {question.options.length > 0 ? (
          <fieldset className="space-y-2">
            <legend className="sr-only">{multi ? 'Choose every correct answer' : 'Choose one answer'}</legend>
            {multi && <p className="text-xs text-slate-500">Choose every correct answer.</p>}
            {question.options.map((o) => {
              const checked = answer.selected_option_ids.includes(o.id)
              return (
                <label
                  key={o.id}
                  className={`flex cursor-pointer items-start gap-3 rounded-md px-3 py-2 ring-1 ${
                    checked ? 'bg-indigo-50 ring-indigo-400 dark:bg-indigo-950/50 dark:ring-indigo-700' : 'ring-slate-200 hover:bg-slate-50 dark:ring-slate-800 dark:hover:bg-slate-800/50'
                  }`}
                >
                  <input
                    type={multi ? 'checkbox' : 'radio'}
                    name={`question-${question.id}`}
                    checked={checked}
                    onChange={() => choose(o.id, multi)}
                    className="mt-1 size-4 accent-indigo-600"
                  />
                  <div className="min-w-0 flex-1">
                    <Markdown>{o.body}</Markdown>
                  </div>
                </label>
              )
            })}
          </fieldset>
        ) : (
          <div className="space-y-1.5">
            <label htmlFor={`answer-${question.id}`} className="block text-sm font-medium">
              Your answer
            </label>
            <textarea
              id={`answer-${question.id}`}
              value={answer.answer_text ?? ''}
              onChange={(e) => write(e.target.value)}
              onBlur={() => void flush()}
              rows={question.type === 'short_answer' ? 3 : 10}
              spellCheck={question.type !== 'coding'}
              className={`block w-full rounded-md border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 ring-inset focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700 ${
                question.type === 'coding' ? 'font-mono' : ''
              }`}
            />
            <p className="text-xs text-slate-500">After submitting, you compare this with the expected answer and grade it yourself.</p>
          </div>
        )}
      </section>

      <div className="flex justify-between">
        <Button variant="secondary" disabled={index === 0} onClick={() => setIndex(index - 1)}>
          ← Previous
        </Button>
        {index < attempt.question_count - 1 ? (
          <Button variant="secondary" onClick={() => setIndex(index + 1)}>
            Next →
          </Button>
        ) : (
          <Button onClick={() => setConfirming(true)}>Finish</Button>
        )}
      </div>

      <ConfirmDialog
        open={confirming}
        title="Submit the quiz?"
        message={
          unanswered > 0
            ? `${unanswered} ${unanswered === 1 ? 'question is' : 'questions are'} not answered yet and will count as wrong.`
            : 'All questions are answered. You can’t change your answers after submitting.'
        }
        confirmLabel="Submit"
        loading={submit.isPending}
        onClose={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false)
          void finish()
        }}
      />
    </div>
  )
}
