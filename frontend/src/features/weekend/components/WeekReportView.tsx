import { Link } from 'react-router'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { Markdown } from '@/features/notes/components/Markdown'
import type { RecommendationType, WeeklyPlan } from '../types'

const recommendationIcons: Record<RecommendationType, string> = {
  carry_over: '↻',
  revise: '◷',
  add_questions: '?',
  take_assessment: '✓',
  keep_going: '★',
}

function Stat({ label, value, note }: { label: string; value: string; note?: string }) {
  return (
    <div className="rounded-xl border-[1.5px] border-slate-300 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
      <p className="text-xs font-bold tracking-widest text-slate-500 uppercase">{label}</p>
      <p className="mt-1 text-2xl font-extrabold">{value}</p>
      {note && <p className="mt-0.5 text-xs text-slate-500">{note}</p>}
    </div>
  )
}

/** The end-of-week report, with the AI coach summary (or the button that writes it). */
export function WeekReportView({ plan, coachLoading, onCoach }: { plan: WeeklyPlan; coachLoading: boolean; onCoach: () => void }) {
  const report = plan.report
  if (!report) return null

  const score = report.assessment?.score_percent ?? null
  const delta = score !== null && report.previous_score_percent !== null ? score - report.previous_score_percent : null

  return (
    <section className="space-y-5 rounded-2xl border-2 border-slate-900 bg-white p-5 shadow-hard dark:border-black dark:bg-slate-900" aria-labelledby="report-heading">
      <h2 id="report-heading" className="text-xl font-extrabold">
        Week report
      </h2>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Stat
          label="Assessment"
          value={score !== null ? `${score}%` : '—'}
          note={
            delta !== null
              ? `${delta >= 0 ? '▲' : '▼'} ${Math.abs(delta)} points vs last week`
              : report.assessment
                ? `${report.assessment.correct_count ?? 0} of ${report.assessment.question_count} correct`
                : 'Not taken'
          }
        />
        <Stat label="Topics completed" value={`${report.topics_completed} / ${report.topics_planned}`} />
        <Stat label="Reviews" value={String(report.reviews.count)} note={report.reviews.again ? `${report.reviews.again} forgotten` : undefined} />
        <Stat label="Questions answered" value={String(report.answers)} />
      </div>

      {report.weak_topics.length > 0 && (
        <div>
          <h3 className="font-bold">Weak topics</h3>
          <ul className="mt-2 flex flex-wrap gap-2">
            {report.weak_topics.map((w) => (
              <li key={w.topic_id}>
                <Link
                  to={`/topics/${w.topic_id}`}
                  className="inline-flex items-center gap-1 rounded-full border-[1.5px] border-slate-900 bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-slate-900 hover:shadow-hard-sm"
                >
                  {w.title} · {Math.round(w.accuracy * 100)}%
                </Link>
              </li>
            ))}
          </ul>
        </div>
      )}

      <div>
        <h3 className="font-bold">Recommendations for next weekend</h3>
        <ul className="mt-2 space-y-1.5">
          {report.recommendations.map((r, i) => (
            <li key={i} className="flex gap-2 text-sm">
              <span className="w-4 shrink-0 text-center font-bold" aria-hidden="true">
                {recommendationIcons[r.type]}
              </span>
              {r.topic_id ? (
                <Link to={`/topics/${r.topic_id}`} className="hover:underline">
                  {r.text}
                </Link>
              ) : (
                <span>{r.text}</span>
              )}
            </li>
          ))}
        </ul>
      </div>

      <div className="rounded-xl border-[1.5px] border-violet-300 bg-violet-50 p-4 dark:border-violet-800 dark:bg-violet-950/40">
        <h3 className="mb-2 text-xs font-bold tracking-widest uppercase">✦ AI coach</h3>
        {plan.coach_summary ? (
          <Markdown>{plan.coach_summary}</Markdown>
        ) : (
          <div className="space-y-2">
            <p className="text-sm text-slate-600 dark:text-slate-300">A short summary of your week with focus areas and practical tips for next weekend.</p>
            <AiButton variant="secondary" onClick={onCoach} loading={coachLoading}>
              Ask the AI coach ✦
            </AiButton>
            <AiOffHint />
          </div>
        )}
      </div>
    </section>
  )
}
