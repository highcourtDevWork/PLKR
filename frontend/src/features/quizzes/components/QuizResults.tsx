import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Badge, type BadgeTone } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Alert } from '@/components/ui/states'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { aiErrorMessage } from '@/features/ai/errors'
import { useGeneration } from '@/features/ai/hooks/useAi'
import { Markdown } from '@/features/notes/components/Markdown'
import { TypeBadge } from '@/features/questions/components/badges'
import { EnrollQuestionsButton } from '@/features/revision/components/EnrollQuestionsButton'
import { useAiGrade, useSelfGrade, useStartAttempt } from '../hooks/useQuizzes'
import type { AttemptQuestion, QuizAttemptDetail } from '../types'

function verdict(item: AttemptQuestion): { label: string; tone: BadgeTone } {
  const r = item.result
  if (!r || r.score === null) return { label: 'Grade it yourself', tone: 'amber' }
  if (r.is_correct) return { label: 'Correct', tone: 'emerald' }
  if (r.score > 0) return { label: 'Partly right', tone: 'amber' }
  return { label: item.answer.answered_at ? 'Wrong' : 'Not answered', tone: 'rose' }
}

const GRADES = [
  { score: 0, label: 'Wrong' },
  { score: 0.5, label: 'Partly right' },
  { score: 1, label: 'Right' },
] as const

function ResultItem({ attemptId, item, number }: { attemptId: number; item: AttemptQuestion; number: number }) {
  const grade = useSelfGrade()
  const { question, answer, result } = item
  const v = verdict(item)
  const written = question.options.length === 0
  const fence = (code: string) => (code.includes('```') ? code : '```' + (question.code_language ?? '') + '\n' + code + '\n```')

  return (
    <li className="space-y-4 rounded-xl bg-white p-5 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-sm font-semibold text-slate-500">Question {number}</span>
        <TypeBadge type={question.type} />
        <Badge tone={v.tone}>{v.label}</Badge>
        {result?.graded_by === 'ai' && <Badge tone="indigo">✦ Graded by AI</Badge>}
      </div>
      <Markdown>{question.stem}</Markdown>

      {!written && (
        <ul className="space-y-2">
          {question.options.map((o) => {
            const correct = result?.correct_option_ids.includes(o.id)
            const chosen = answer.selected_option_ids.includes(o.id)
            return (
              <li
                key={o.id}
                className={`rounded-md px-3 py-2 text-sm ring-1 ${
                  correct
                    ? 'bg-emerald-50 ring-emerald-300 dark:bg-emerald-950/40 dark:ring-emerald-800'
                    : chosen
                      ? 'bg-rose-50 ring-rose-300 dark:bg-rose-950/40 dark:ring-rose-800'
                      : 'ring-slate-200 dark:ring-slate-800'
                }`}
              >
                <div className="flex items-start gap-2">
                  <span aria-hidden="true">{correct ? '✓' : chosen ? '✗' : '·'}</span>
                  <div className="min-w-0 flex-1">
                    <Markdown>{o.body}</Markdown>
                    {o.explanation && <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{o.explanation}</p>}
                  </div>
                  <span className="sr-only">
                    {[correct && 'correct answer', chosen && 'your choice'].filter(Boolean).join(', ')}
                  </span>
                </div>
              </li>
            )
          })}
        </ul>
      )}

      {written && (
        <div className="grid gap-4 lg:grid-cols-2">
          <div>
            <h3 className="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">Your answer</h3>
            {answer.answer_text?.trim() ? (
              <pre className={`rounded-md bg-slate-50 p-3 text-sm whitespace-pre-wrap dark:bg-slate-800/50 ${question.type === 'coding' ? 'font-mono' : 'font-sans'}`}>
                {answer.answer_text}
              </pre>
            ) : (
              <p className="text-sm text-slate-500">No answer.</p>
            )}
          </div>
          <div>
            <h3 className="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">Expected answer</h3>
            {result?.expected_answer ? (
              <Markdown>{question.type === 'coding' ? fence(result.expected_answer) : result.expected_answer}</Markdown>
            ) : (
              <p className="text-sm text-slate-500">No model answer was written for this question.</p>
            )}
          </div>
        </div>
      )}

      {result?.ai_feedback && (
        <section className="rounded-md bg-indigo-50/60 p-3 ring-1 ring-indigo-100 dark:bg-indigo-950/30 dark:ring-indigo-900" aria-label={`AI feedback on question ${number}`}>
          <h3 className="mb-1 text-xs font-semibold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
            ✦ AI feedback{result.graded_by === 'self' && ' (you changed the grade)'}
          </h3>
          <Markdown>{result.ai_feedback}</Markdown>
        </section>
      )}

      {written && answer.answered_at && (
        <div className="flex flex-wrap items-center gap-2" role="group" aria-label={`Grade your answer to question ${number}`}>
          <span className="text-sm text-slate-600 dark:text-slate-300">How did you do?</span>
          {GRADES.map((g) => (
            <Button
              key={g.score}
              variant={result?.score === g.score ? 'primary' : 'secondary'}
              aria-pressed={result?.score === g.score}
              disabled={grade.isPending}
              onClick={() => grade.mutate({ attemptId, questionId: question.id, score: g.score })}
            >
              {g.label}
            </Button>
          ))}
        </div>
      )}

      {result?.explanation && (
        <div className="rounded-md bg-slate-50 p-3 dark:bg-slate-800/50">
          <h3 className="mb-1 text-xs font-semibold tracking-wide text-slate-500 uppercase">Explanation</h3>
          <Markdown>{result.explanation}</Markdown>
        </div>
      )}
      {result && result.references.length > 0 && (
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
    </li>
  )
}

/** "Grade with AI ✦": queues grading of the ungraded written answers and follows the generation until it is done. */
function AiGradePanel({ attemptId, ungraded }: { attemptId: number; ungraded: number }) {
  const grade = useAiGrade()
  const [generationId, setGenerationId] = useState<number | null>(null)
  const { data: generation } = useGeneration(generationId)
  const running = grade.isPending || generation?.status === 'queued' || generation?.status === 'running'

  if (ungraded === 0 && !generation) return null

  return (
    <div className="space-y-2 rounded-xl bg-white p-4 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800" aria-live="polite">
      <div className="flex flex-wrap items-center gap-3">
        {ungraded > 0 && (
          <AiButton variant="secondary" loading={running} onClick={() => grade.mutate(attemptId, { onSuccess: (g) => setGenerationId(g.id) })}>
            Grade with AI ✦
          </AiButton>
        )}
        {running && generation && <span className="text-sm text-slate-500">Grading your written answers… this can take a minute.</span>}
        {generation?.status === 'succeeded' && <span className="text-sm text-emerald-700 dark:text-emerald-300">Graded. The feedback is under each answer; you can still change a grade.</span>}
        {generation?.status === 'failed' && (
          <span className="text-sm text-red-700 dark:text-red-300">{generation.error ?? 'AI grading failed.'} Nothing was graded.</span>
        )}
        <AiOffHint />
      </div>
      {grade.isError && <Alert>{aiErrorMessage(grade.error, 'This quiz attempt no longer exists.')}</Alert>}
    </div>
  )
}

/** A submitted attempt: the score, every question with the right answer, and self-grading of written answers. */
export function QuizResults({ attempt }: { attempt: QuizAttemptDetail }) {
  const navigate = useNavigate()
  const start = useStartAttempt()
  const toGrade = attempt.questions.filter((q) => q.result && q.result.score === null).length
  // What AI grading takes: answered written answers without a score.
  const ungraded = attempt.questions.filter((q) => q.question.options.length === 0 && q.answer.answered_at && q.result?.score === null).length
  // Wrong and partly right answers (ungraded written answers aren't known to be wrong yet).
  const missed = attempt.questions
    .filter((q) => q.result && (q.result.is_correct === false || (q.result.score !== null && q.result.score < 1)))
    .map((q) => q.question.id)

  const retake = () =>
    start.mutate(
      attempt.quiz_id
        ? { quiz_id: attempt.quiz_id }
        : { scope_type: attempt.scope.type, scope_id: attempt.scope.id, mode: attempt.mode, question_count: attempt.question_count, time_limit_seconds: null, difficulty_min: null, difficulty_max: null, types: null },
      { onSuccess: (next) => navigate(`/quizzes/attempts/${next.id}`) },
    )

  return (
    <div className="space-y-6">
      <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <Link to="/quizzes" className="hover:text-indigo-600">
          Quizzes
        </Link>
        <span className="mx-1">/</span>
        <Link to="/quizzes/history" className="hover:text-indigo-600">
          History
        </Link>
      </nav>

      <header className="flex flex-wrap items-end justify-between gap-4 rounded-xl bg-white p-6 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
        <div>
          <h1 className="text-xl font-semibold tracking-tight">{attempt.title}</h1>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
            {attempt.scope.title ?? 'Deleted scope'} · {attempt.mode === 'assessment' ? 'Assessment' : 'Practice'}
            {attempt.timed_out && ' · time ran out'}
          </p>
        </div>
        <div className="text-right">
          <p className="text-4xl font-bold tabular-nums" aria-label="Score">
            {attempt.percentage ?? 0}%
          </p>
          <p className="text-sm text-slate-500">
            {attempt.correct_count ?? 0} of {attempt.question_count} correct · {attempt.score ?? 0} / {attempt.max_score ?? attempt.question_count} points
          </p>
        </div>
        <div className="flex w-full flex-wrap gap-2">
          <Button onClick={retake} loading={start.isPending}>
            Retake
          </Button>
          <Button variant="secondary" onClick={() => navigate('/quizzes')}>
            Back to quizzes
          </Button>
          {missed.length > 0 && (
            <EnrollQuestionsButton
              questionIds={missed}
              label={`Add ${missed.length === 1 ? 'the wrong one' : `${missed.length} wrong ones`} to revision`}
            />
          )}
        </div>
      </header>

      {toGrade > 0 && (
        <Alert tone="success">
          Compare your {toGrade === 1 ? 'written answer' : `${toGrade} written answers`} with the expected answer and grade{' '}
          {toGrade === 1 ? 'it' : 'them'} below to finish the score{ungraded > 0 ? ', or let the AI grade them' : ''}.
        </Alert>
      )}
      <AiGradePanel attemptId={attempt.id} ungraded={ungraded} />

      <ol className="space-y-4">
        {attempt.questions.map((item, i) => (
          <ResultItem key={item.question.id} attemptId={attempt.id} item={item} number={i + 1} />
        ))}
      </ol>
    </div>
  )
}
