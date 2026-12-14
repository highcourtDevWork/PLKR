import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { runCode, type OutputLine, type RunnableLanguage } from '@/features/workspace/runners/runCode'
import { LANGUAGES, languageInfo, type CodeLanguage } from '@/features/workspace/types'
import { toApiError } from '@/lib/errors'
import { useAnswerTurn, useEndSession } from '../hooks/useInterviews'
import { useSpeechRecognition } from '../hooks/useSpeechRecognition'
import type { InterviewSession, InterviewTurn } from '../types'

const CodeEditor = lazy(() => import('@/features/workspace/components/CodeEditor'))

const fieldClass =
  'rounded-lg border-[1.5px] border-slate-900 bg-white px-3 py-1.5 text-sm focus:shadow-hard-sm focus:outline-none dark:border-black dark:bg-slate-900'

/** Time left on the server's clock (from the last response), ticking every second. */
function useTimeLeft(session: InterviewSession): number {
  const initial = Math.max(0, new Date(session.expires_at).getTime() - new Date(session.server_now).getTime())
  const [ms, setMs] = useState(initial)
  useEffect(() => {
    const since = Date.now()
    const timer = window.setInterval(() => setMs(Math.max(0, initial - (Date.now() - since))), 1000)
    return () => window.clearInterval(timer)
  }, [initial])
  return Math.min(ms, initial)
}

function Bubble({ who, children }: { who: 'interviewer' | 'you'; children: React.ReactNode }) {
  return (
    <div className={`flex ${who === 'you' ? 'justify-end' : ''}`}>
      <div
        className={`max-w-[85%] rounded-2xl border-[1.5px] px-4 py-3 text-sm whitespace-pre-wrap ${
          who === 'you' ? 'border-indigo-300 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950/40' : 'border-slate-300 bg-white dark:border-slate-800 dark:bg-slate-900'
        }`}
      >
        <p className="mb-1 text-[11px] font-bold tracking-widest text-slate-500 uppercase">{who === 'you' ? 'You' : 'Interviewer'}</p>
        {children}
      </div>
    </div>
  )
}

function AnsweredTurn({ turn }: { turn: InterviewTurn }) {
  return (
    <>
      <Bubble who="interviewer">{turn.prompt}</Bubble>
      <Bubble who="you">
        {turn.answer_text && <p>{turn.answer_text}</p>}
        {turn.code && <pre className="mt-2 overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-xs text-slate-100">{turn.code}</pre>}
        {(turn.time_complexity || turn.space_complexity) && (
          <p className="mt-1 text-xs text-slate-500">
            Time {turn.time_complexity || '–'} · Space {turn.space_complexity || '–'}
          </p>
        )}
        {!turn.answer_text && !turn.code && <p className="text-slate-400">(no answer)</p>}
      </Bubble>
    </>
  )
}

/** The current prompt's answer box: text with dictation, plus the code editor for coding prompts. */
function AnswerBox({ session, turn }: { session: InterviewSession; turn: InterviewTurn }) {
  const answer = useAnswerTurn()
  const [text, setText] = useState('')
  const [code, setCode] = useState(() => (turn.is_coding ? languageInfo(turn.code_language ?? 'javascript').starter : ''))
  const [language, setLanguage] = useState<CodeLanguage>(turn.code_language ?? 'javascript')
  const [time, setTime] = useState('')
  const [space, setSpace] = useState('')
  const [output, setOutput] = useState<OutputLine[]>([])
  const [running, setRunning] = useState(false)
  const speech = useSpeechRecognition((phrase) => setText((t) => (t ? `${t} ${phrase}` : phrase)))

  const runnable = languageInfo(language).run === 'console'
  const run = async () => {
    setOutput([])
    setRunning(true)
    await runCode(language as RunnableLanguage, code, { onOutput: (line) => setOutput((o) => [...o, line]) })
    setRunning(false)
  }

  const submit = () => {
    speech.stop()
    answer.mutate({
      id: session.id,
      input: turn.is_coding
        ? { answer_text: text.trim() || null, code: code.trim() ? code : null, code_language: code.trim() ? language : null, time_complexity: time.trim() || null, space_complexity: space.trim() || null }
        : { answer_text: text.trim() },
    })
  }
  const canSubmit = turn.is_coding ? text.trim() !== '' || code.trim() !== '' : text.trim() !== ''
  const failure = answer.isError ? toApiError(answer.error) : null

  return (
    <div className="space-y-3 rounded-2xl border-2 border-slate-900 bg-white p-4 shadow-hard dark:border-black dark:bg-slate-900">
      {turn.is_coding && (
        <div className="space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <label className="sr-only" htmlFor="interview-language">
              Language
            </label>
            <select id="interview-language" className={fieldClass} value={language} onChange={(e) => setLanguage(e.target.value as CodeLanguage)}>
              {LANGUAGES.filter((l) => l.value !== 'html').map((l) => (
                <option key={l.value} value={l.value}>
                  {l.label}
                </option>
              ))}
            </select>
            <Button variant="secondary" onClick={() => void run()} disabled={!runnable || running} loading={running} title={runnable ? 'Ctrl+Enter' : 'Only JavaScript and Python run in the browser'}>
              ▶ Run
            </Button>
          </div>
          <div className="grid gap-3 lg:grid-cols-2">
            <div className="h-72 overflow-hidden rounded-xl border-[1.5px] border-slate-900 dark:border-black">
              <Suspense fallback={<div className="h-full animate-pulse bg-slate-100 dark:bg-slate-800" />}>
                <CodeEditor value={code} language={language} onChange={setCode} onRun={() => runnable && void run()} />
              </Suspense>
            </div>
            <pre aria-label="Output" className="h-72 overflow-auto rounded-xl border-[1.5px] border-slate-300 p-3 font-mono text-xs whitespace-pre-wrap dark:border-slate-800">
              {output.length === 0 ? <span className="text-slate-400">{runnable ? 'Run your code to test it.' : 'This language can’t run in the browser; explain how you tested it.'}</span> : output.map((l, i) => <div key={i} className={l.stream === 'stderr' ? 'text-rose-700 dark:text-rose-400' : ''}>{l.text}</div>)}
            </pre>
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <input className={fieldClass} aria-label="Time complexity" placeholder="Time complexity, e.g. O(n log n)" maxLength={64} value={time} onChange={(e) => setTime(e.target.value)} />
            <input className={fieldClass} aria-label="Space complexity" placeholder="Space complexity, e.g. O(n)" maxLength={64} value={space} onChange={(e) => setSpace(e.target.value)} />
          </div>
        </div>
      )}

      <div className="space-y-1.5">
        <label htmlFor="interview-answer" className="text-sm font-medium">
          {turn.is_coding ? 'Explain your approach' : 'Your answer'}
        </label>
        <textarea
          id="interview-answer"
          rows={turn.is_coding ? 3 : 6}
          value={text}
          maxLength={10000}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && (e.ctrlKey || e.metaKey) && canSubmit && submit()}
          className="block w-full rounded-lg border-[1.5px] border-slate-900 bg-white px-3 py-2 text-sm focus:shadow-hard-sm focus:outline-none dark:border-black dark:bg-slate-900"
          placeholder="Answer as you would in the interview: structure, examples, trade-offs."
        />
        {speech.listening && speech.interim && <p className="text-xs text-slate-500 italic">… {speech.interim}</p>}
        {speech.error && <p className="text-xs text-rose-700">{speech.error}</p>}
      </div>

      {failure && <Alert>{Object.values(failure.errors)[0]?.[0] ?? failure.message}</Alert>}

      <div className="flex flex-wrap items-center gap-2">
        <Button onClick={submit} disabled={!canSubmit} loading={answer.isPending}>
          Submit answer
        </Button>
        {speech.supported && (
          <Button
            variant="secondary"
            onClick={speech.listening ? speech.stop : speech.start}
            aria-pressed={speech.listening}
            title="Dictate with your browser's speech recognition (the audio goes to the browser's speech service)"
          >
            {speech.listening ? '■ Stop dictation' : '🎤 Dictate'}
          </Button>
        )}
        {answer.isPending && <span className="text-sm text-slate-500">The interviewer is reading your answer…</span>}
        <span className="ml-auto hidden text-xs text-slate-500 sm:inline">Ctrl+Enter submits</span>
      </div>
    </div>
  )
}

/** A running interview: the conversation so far and the answer box for the current prompt. */
export function InterviewRoom({ session }: { session: InterviewSession }) {
  const end = useEndSession()
  const [confirmEnd, setConfirmEnd] = useState(false)
  const msLeft = useTimeLeft(session)
  const turns = session.turns ?? []
  const current = turns.find((t) => t.id === session.current_turn_id)
  const asked = turns.filter((t) => t.kind === 'question').length
  const bottom = useRef<HTMLDivElement>(null)

  useEffect(() => bottom.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' }), [turns.length])

  const minutes = Math.floor(msLeft / 60000)
  const seconds = Math.floor((msLeft % 60000) / 1000)

  return (
    <div className="space-y-5">
      <header className="sticky top-16 z-10 flex flex-wrap items-center gap-3 rounded-xl border-[1.5px] border-slate-300 bg-white/95 px-4 py-2 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <h1 className="font-extrabold">
          {session.track_label} · <span className="capitalize">{session.seniority}</span>
        </h1>
        <Badge tone="violet">
          Question {Math.max(asked, 1)} of {session.settings.question_count}
        </Badge>
        <span role="timer" aria-label="Time left" className={`font-mono text-sm font-bold ${msLeft === 0 ? 'text-rose-700' : msLeft < 120000 ? 'text-amber-700' : ''}`}>
          ◷ {msLeft === 0 ? 'Time is up: answer this last one' : `${minutes}:${String(seconds).padStart(2, '0')}`}
        </span>
        <Button variant="ghost" className="ml-auto" onClick={() => setConfirmEnd(true)}>
          End interview
        </Button>
      </header>

      <div className="space-y-3">
        {turns.filter((t) => t.answered_at).map((t) => (
          <AnsweredTurn key={t.id} turn={t} />
        ))}
        {current && (
          <>
            <Bubble who="interviewer">
              {current.kind === 'follow_up' && <Badge tone="amber">Follow-up</Badge>} {current.is_coding && <Badge tone="indigo">Coding</Badge>}
              <p className={current.kind === 'follow_up' || current.is_coding ? 'mt-2' : ''}>{current.prompt}</p>
            </Bubble>
            <AnswerBox key={current.id} session={session} turn={current} />
          </>
        )}
        <div ref={bottom} />
      </div>

      <ConfirmDialog
        open={confirmEnd}
        title="End the interview now?"
        message="Your answers so far are evaluated and you get the report. The current question stays unanswered."
        confirmLabel="End interview"
        confirmVariant="primary"
        loading={end.isPending}
        onClose={() => setConfirmEnd(false)}
        onConfirm={() => end.mutate(session.id, { onSettled: () => setConfirmEnd(false) })}
      />
    </div>
  )
}
