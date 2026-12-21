import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { TextareaField } from '@/components/ui/fields'
import { Alert, Card, EmptyState, ErrorState } from '@/components/ui/states'
import { AiOffHint } from '@/features/ai/components/AiGate'
import { useAiStatus } from '@/features/ai/hooks/useAi'
import { Markdown } from '@/features/notes/components/Markdown'
import { useSpeechRecognition } from '@/hooks/useSpeechRecognition'
import { toApiError } from '@/lib/errors'
import { useCreateSubmission, usePrompts, useRequestFeedback } from '../hooks/useEnglish'
import { MAX_TEXT, MIN_TEXT, PRACTICE_KINDS, type PracticePrompt } from '../types'

type Kind = (typeof PRACTICE_KINDS)[number]

const englishVoice = () => (navigator.language?.startsWith('en') ? navigator.language : 'en-US')

function AnswerForm({ kind, prompt }: { kind: Kind; prompt: PracticePrompt | null }) {
  const navigate = useNavigate()
  const { configured } = useAiStatus()
  const save = useCreateSubmission()
  const feedback = useRequestFeedback()
  const [text, setText] = useState('')
  const [dictated, setDictated] = useState(false)
  const speech = useSpeechRecognition((phrase) => {
    setDictated(true)
    setText((t) => (t ? `${t} ${phrase}` : phrase))
  }, englishVoice())

  const length = text.trim().length
  const busy = save.isPending || feedback.isPending
  const failure = save.isError ? toApiError(save.error) : null

  const submit = async () => {
    speech.stop()
    try {
      const submission = await save.mutateAsync({ practice_prompt_id: prompt?.id, kind: kind.value, response_text: text.trim(), is_spoken: dictated })
      // The text is saved now. If feedback fails, the next page shows the text and offers it again.
      if (configured) await feedback.mutateAsync(submission.id).catch(() => undefined)
      navigate(`/english/submissions/${submission.id}`)
    } catch {
      // Saving failed: shown below, with the text still in the box.
    }
  }

  return (
    <div className="space-y-4">
      <TextareaField
        label={kind.spoken ? 'Your answer: speak or type' : 'Your text'}
        rows={10}
        maxLength={MAX_TEXT}
        value={text}
        onChange={(e) => {
          setText(e.target.value)
          if (e.target.value === '') setDictated(false)
        }}
        hint={`${length} of ${MAX_TEXT} characters`}
      />
      {speech.listening && <p className="text-sm text-slate-500 italic">{speech.interim ? `… ${speech.interim}` : 'Listening…'}</p>}
      {speech.error && <Alert>{speech.error}</Alert>}
      {failure && <Alert>{Object.values(failure.errors)[0]?.[0] ?? failure.message}</Alert>}
      <div className="flex flex-wrap items-center gap-2">
        <Button onClick={() => void submit()} disabled={length < MIN_TEXT || busy} loading={busy}>
          {configured ? 'Get feedback ✦' : 'Save'}
        </Button>
        {speech.supported && (
          <Button
            variant="secondary"
            onClick={speech.listening ? speech.stop : speech.start}
            aria-pressed={speech.listening}
            title="Uses your browser's speech recognition. The audio goes to the browser's speech service."
          >
            {speech.listening ? '■ Stop' : '🎤 Speak'}
          </Button>
        )}
        {feedback.isPending && <span className="text-sm text-slate-500">Reading your text…</span>}
      </div>
      {kind.spoken && !speech.supported && <p className="text-xs text-slate-500">This browser can’t turn speech into text. Use Chrome or Edge, or type what you would say.</p>}
      <AiOffHint />
    </div>
  )
}

function Practice({ kind }: { kind: Kind }) {
  const { data: prompts, isPending, isError, error, refetch } = usePrompts(kind.value)
  // undefined: nothing picked yet, so suggest one; null: the user's own text.
  const [picked, setPicked] = useState<number | null | undefined>(undefined)

  if (isPending) return <div className="h-64 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  const suggested = prompts.find((p) => !p.submissions_count) ?? prompts[0]
  const prompt = picked === null ? null : (prompts.find((p) => p.id === picked) ?? suggested ?? null)
  const itemClass = (active: boolean) =>
    `flex w-full items-center gap-2 rounded-lg border-2 px-3 py-2 text-left text-sm ${active ? 'border-slate-900 bg-indigo-200 font-semibold text-slate-900' : 'border-transparent hover:bg-slate-100 dark:hover:bg-slate-800'}`

  return (
    <div className="grid items-start gap-5 lg:grid-cols-[300px_minmax(0,1fr)]">
      <Card title="Exercises">
        <ul className="space-y-1">
          {prompts.map((p) => (
            <li key={p.id}>
              <button type="button" className={itemClass(prompt?.id === p.id)} aria-pressed={prompt?.id === p.id} onClick={() => setPicked(p.id)}>
                <span className="flex-1">{p.title}</span>
                {!!p.submissions_count && <span aria-label="done">✓</span>}
              </button>
            </li>
          ))}
          <li>
            <button type="button" className={itemClass(prompt === null)} aria-pressed={prompt === null} onClick={() => setPicked(null)}>
              My own text
            </button>
          </li>
        </ul>
      </Card>
      <Card>
        <div className="space-y-5">
          {prompt ? (
            <div className="space-y-2">
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-lg font-bold">{prompt.title}</h2>
                <Badge>{prompt.level}</Badge>
              </div>
              <Markdown>{prompt.body}</Markdown>
            </div>
          ) : (
            <div className="space-y-1">
              <h2 className="text-lg font-bold">My own text</h2>
              <p className="text-sm text-slate-600 dark:text-slate-300">
                Check something you wrote yourself. It is sent to the AI provider, so remove names, passwords and confidential details first.
              </p>
            </div>
          )}
          {/* A new exercise starts with an empty box. */}
          <AnswerForm key={prompt?.id ?? 'own'} kind={kind} prompt={prompt} />
        </div>
      </Card>
    </div>
  )
}

/** /english/practice/:kind: choose an exercise, then write or speak. */
export default function PracticePage() {
  const { kind: value } = useParams()
  const kind = PRACTICE_KINDS.find((k) => k.value === value)

  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <Link to="/english" className="text-sm font-semibold hover:underline">
          ← English
        </Link>
        <h1 className="text-3xl font-extrabold tracking-tight">{kind?.label ?? 'Practice'}</h1>
        {kind && <p className="text-sm text-slate-600 dark:text-slate-300">{kind.description}</p>}
      </header>
      {kind ? <Practice key={kind.value} kind={kind} /> : <EmptyState title="Unknown exercise type" description="Go back to English and pick one." />}
    </div>
  )
}
