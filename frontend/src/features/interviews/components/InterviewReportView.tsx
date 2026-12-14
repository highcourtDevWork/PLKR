import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import type { InterviewSession, InterviewTurn } from '../types'

const RUBRIC: { key: 'correctness' | 'depth' | 'communication' | 'problem_solving'; label: string }[] = [
  { key: 'correctness', label: 'Correctness' },
  { key: 'depth', label: 'Depth' },
  { key: 'communication', label: 'Communication' },
  { key: 'problem_solving', label: 'Problem solving' },
]

const scoreTone = (score: number, max: number) => (score / max >= 0.7 ? 'emerald' : score / max >= 0.5 ? 'amber' : 'rose')

function List({ title, items }: { title: string; items: string[] }) {
  if (items.length === 0) return null
  return (
    <div>
      <h3 className="font-bold">{title}</h3>
      <ul className="mt-1 list-inside list-disc space-y-0.5 text-sm text-slate-700 dark:text-slate-300">
        {items.map((item, i) => (
          <li key={i}>{item}</li>
        ))}
      </ul>
    </div>
  )
}

function TurnReview({ turn }: { turn: InterviewTurn }) {
  return (
    <details className="rounded-xl border-[1.5px] border-slate-300 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
      <summary className="flex cursor-pointer items-center gap-2 text-sm font-semibold">
        {turn.score !== null ? <Badge tone={scoreTone(turn.score, 10)}>{turn.score}/10</Badge> : <Badge>Not answered</Badge>}
        {turn.kind === 'follow_up' && <Badge tone="amber">Follow-up</Badge>}
        <span className="min-w-0 flex-1 truncate">{turn.prompt}</span>
      </summary>
      <div className="mt-3 space-y-2 text-sm">
        <p className="whitespace-pre-wrap">
          <strong>Question:</strong> {turn.prompt}
        </p>
        {turn.answer_text && (
          <p className="whitespace-pre-wrap">
            <strong>Your answer:</strong> {turn.answer_text}
          </p>
        )}
        {turn.code && <pre className="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-xs text-slate-100">{turn.code}</pre>}
        {turn.evaluation && (
          <div className="rounded-lg bg-violet-50 p-3 dark:bg-violet-950/40">
            <p>{turn.evaluation.feedback}</p>
            {turn.evaluation.gaps.length > 0 && <p className="mt-1 text-xs text-slate-600 dark:text-slate-400">Missing: {turn.evaluation.gaps.join(' · ')}</p>}
          </div>
        )}
        {turn.topic && (
          <Link to={`/topics/${turn.topic.id}`} className="text-xs font-semibold underline">
            Revise “{turn.topic.title}”
          </Link>
        )}
      </div>
    </details>
  )
}

/** The debrief of a finished interview. */
export function InterviewReportView({ session }: { session: InterviewSession }) {
  const report = session.report
  if (!report) return null

  return (
    <div className="space-y-6">
      <section aria-labelledby="interview-report" className="space-y-5 rounded-2xl border-2 border-slate-900 bg-white p-5 shadow-hard dark:border-black dark:bg-slate-900">
        <div className="flex flex-wrap items-end gap-6">
          <div>
            <h2 id="interview-report" className="text-xs font-bold tracking-widest text-slate-500 uppercase">
              Interview score
            </h2>
            <p className="text-5xl font-extrabold">
              {session.overall_score !== null ? Math.round(session.overall_score) : '–'}
              <span className="text-lg text-slate-500">/100</span>
            </p>
            <p className="text-xs text-slate-500">
              {report.answered} of {report.asked} prompts answered
            </p>
          </div>
          {report.rubric && (
            <dl className="grid flex-1 gap-2 sm:grid-cols-2">
              {RUBRIC.map((r) => (
                <div key={r.key}>
                  <dt className="flex justify-between text-xs font-semibold">
                    <span>{r.label}</span>
                    <span>{report.rubric![r.key]}/5</span>
                  </dt>
                  <dd className="mt-1 h-2 overflow-hidden rounded-full border border-slate-900 bg-white dark:border-black dark:bg-slate-800">
                    <div className="h-full bg-indigo-400" style={{ width: `${(report.rubric![r.key] / 5) * 100}%` }} />
                  </dd>
                </div>
              ))}
            </dl>
          )}
        </div>

        <p className="text-sm">{report.summary}</p>
        {report.closing && <p className="text-sm text-slate-500 italic">“{report.closing}”</p>}

        <div className="grid gap-5 md:grid-cols-3">
          <List title="Strengths" items={report.strengths} />
          <List title="Weaknesses" items={report.weaknesses} />
          <List title="Next steps" items={report.recommendations} />
        </div>

        {report.weak_topics.length > 0 && (
          <div>
            <h3 className="font-bold">Weak topics</h3>
            <ul className="mt-2 flex flex-wrap gap-2">
              {report.weak_topics.map((t) => (
                <li key={t.topic_id}>
                  <Link
                    to={`/topics/${t.topic_id}`}
                    className="inline-flex rounded-full border-[1.5px] border-slate-900 bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-slate-900 hover:shadow-hard-sm"
                  >
                    {t.title} · {t.average}/10
                  </Link>
                </li>
              ))}
            </ul>
            <p className="mt-2 text-xs text-slate-500">These are suggested on the practice day of your next weekend plan.</p>
          </div>
        )}
      </section>

      <section aria-label="Questions and feedback" className="space-y-2">
        <h2 className="font-bold">Question by question</h2>
        {(session.turns ?? []).map((t) => (
          <TurnReview key={t.id} turn={t} />
        ))}
      </section>
    </div>
  )
}
