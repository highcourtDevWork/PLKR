import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Badge, ProgressBar, type BadgeTone } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { useAiStatus } from '@/features/ai/hooks/useAi'
import { StatusDot } from '@/features/learning-paths/components/badges'
import { useRevisionSummary } from '@/features/revision/hooks/useRevision'
import { toApiError } from '@/lib/errors'
import { formatDay, formatMinutes, formatWeek, weekdayLabel } from '../format'
import { useCoachPlan, useCompletePlan, useDeletePlan, useStartAssessment } from '../hooks/useWeekend'
import type { PlanReason, PlanTopic, WeeklyPlan } from '../types'
import { WeekReportView } from './WeekReportView'

const reasons: Record<PlanReason, { label: string; tone: BadgeTone }> = {
  new: { label: 'New', tone: 'slate' },
  continue: { label: 'Continue', tone: 'amber' },
  carry_over: { label: 'Carried over', tone: 'violet' },
  weak: { label: 'Weak spot', tone: 'rose' },
}

function TopicCard({ topic }: { topic: PlanTopic }) {
  const done = topic.status === 'completed'
  return (
    <li className={`rounded-xl border-[1.5px] p-3 ${done ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/40' : 'border-slate-300 bg-white dark:border-slate-800 dark:bg-slate-900'}`}>
      <div className="flex items-start gap-2">
        <span className="mt-1.5">
          <StatusDot status={topic.status} />
        </span>
        <div className="min-w-0 flex-1">
          {topic.is_deleted ? (
            <span className="font-semibold text-slate-400 line-through">{topic.title ?? 'Deleted topic'}</span>
          ) : (
            <Link to={`/topics/${topic.topic_id}`} className={`font-semibold hover:underline ${done ? 'line-through decoration-2' : ''}`}>
              {topic.title}
            </Link>
          )}
          <p className="truncate text-xs text-slate-500">
            {[topic.learning_path?.title, topic.module?.title].filter(Boolean).join(' · ')}
          </p>
          <div className="mt-2 flex flex-wrap items-center gap-1.5">
            <Badge tone={reasons[topic.reason].tone}>{reasons[topic.reason].label}</Badge>
            {topic.estimated_minutes && <Badge tone="amber">◷ {topic.estimated_minutes} min</Badge>}
            {topic.question_count === 0 ? (
              <Link to={`/topics/${topic.topic_id}?tab=questions`} className="text-xs text-rose-700 underline dark:text-rose-400">
                No questions yet
              </Link>
            ) : (
              <span className="text-xs text-slate-500">{topic.question_count} questions</span>
            )}
          </div>
        </div>
      </div>
    </li>
  )
}

function DayColumn({ heading, subheading, topics, children }: { heading: string; subheading: string; topics: PlanTopic[]; children?: React.ReactNode }) {
  return (
    <section className="space-y-3 rounded-2xl border-[1.5px] border-slate-300 bg-slate-100/60 p-4 dark:border-slate-800 dark:bg-slate-900/60">
      <header>
        <h2 className="text-lg font-extrabold">{heading}</h2>
        <p className="text-xs text-slate-500">{subheading}</p>
      </header>
      {topics.length > 0 && (
        <ul className="space-y-2">
          {topics.map((t) => (
            <TopicCard key={t.id} topic={t} />
          ))}
        </ul>
      )}
      {children}
    </section>
  )
}

function ChecklistItem({ done, title, children }: { done: boolean; title: string; children: React.ReactNode }) {
  return (
    <li className="flex items-start gap-3 rounded-xl border-[1.5px] border-slate-300 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
      <span
        className={`mt-0.5 grid size-5 shrink-0 place-items-center rounded-md border-2 text-xs ${done ? 'border-emerald-600 bg-emerald-500 text-white' : 'border-slate-400'}`}
        aria-hidden="true"
      >
        {done && '✓'}
      </span>
      <div className="min-w-0 flex-1">
        <p className="font-semibold">
          {title}
          <span className="sr-only">{done ? ' (done)' : ''}</span>
        </p>
        <div className="mt-1 text-sm text-slate-600 dark:text-slate-300">{children}</div>
      </div>
    </li>
  )
}

/** A week's plan: learning day(s), the practice day with its checklist, and the report once finished. */
export function PlanView({ plan }: { plan: WeeklyPlan }) {
  const navigate = useNavigate()
  const { configured: aiOn } = useAiStatus()
  const { data: revision } = useRevisionSummary()
  const assessment = useStartAssessment()
  const complete = useCompletePlan()
  const coach = useCoachPlan()
  const discard = useDeletePlan()
  const [confirm, setConfirm] = useState<'finish' | 'discard' | null>(null)

  const topics = plan.topics ?? []
  const learn = topics.filter((t) => t.day === 'learn')
  const practice = topics.filter((t) => t.day === 'practice')
  const completed = topics.filter((t) => t.status === 'completed').length
  const minutes = learn.reduce((sum, t) => sum + (t.estimated_minutes ?? 30), 0)
  const questions = topics.reduce((sum, t) => sum + t.question_count, 0)
  const active = plan.status === 'active'
  const dueReviews = revision ? revision.due_now + revision.new_available : 0
  const running = plan.assessment?.status === 'in_progress'
  const error = [assessment, complete, coach, discard].find((m) => m.isError)?.error

  const startAssessment = () => assessment.mutate(plan.id, { onSuccess: ({ attempt_id }) => navigate(`/quizzes/attempts/${attempt_id}`) })
  const finish = () =>
    complete.mutate(plan.id, {
      onSuccess: () => {
        setConfirm(null)
        if (aiOn) coach.mutate(plan.id)
      },
      onError: () => setConfirm(null),
    })

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-start justify-between gap-4">
        <div className="space-y-2">
          <p className="text-xs font-bold tracking-widest text-slate-500 uppercase">Weekend sprint</p>
          <h1 className="text-3xl font-extrabold tracking-tight">Week of {formatWeek(plan.week_start, plan.week_end)}</h1>
          <div className="flex flex-wrap items-center gap-2">
            {plan.status === 'completed' ? <Badge tone="emerald">Finished</Badge> : <Badge tone="indigo">In progress</Badge>}
            {plan.learning_paths.map((p) => (
              <Link key={p.id} to={`/paths/${p.id}`} className="text-sm font-semibold underline decoration-indigo-400 decoration-2 underline-offset-2">
                {p.title}
              </Link>
            ))}
          </div>
        </div>
        {active && (
          <div className="flex flex-wrap gap-2">
            <Button variant="ghost" onClick={() => setConfirm('discard')}>
              Re-plan
            </Button>
            <Button onClick={() => setConfirm('finish')} disabled={running}>
              Finish week
            </Button>
          </div>
        )}
      </header>

      <div className="max-w-xl space-y-1">
        <ProgressBar value={topics.length ? (completed / topics.length) * 100 : 0} label="Week progress" />
        <p className="text-xs text-slate-500">
          {completed} of {topics.length} topics completed · about {formatMinutes(minutes)} of new material
        </p>
      </div>

      {error && <Alert>{toApiError(error).errors.scope_id?.[0] ?? toApiError(error).message}</Alert>}

      {plan.status === 'completed' && plan.report && <WeekReportView plan={plan} coachLoading={coach.isPending} onCoach={() => coach.mutate(plan.id)} />}

      <div className="grid items-start gap-5 lg:grid-cols-2">
        <DayColumn
          heading={`${plan.learn_days.map((d) => weekdayLabel(d.weekday)).join(' & ')} · Learn`}
          subheading={`${plan.learn_days.map((d) => formatDay(d.date)).join(', ')}: study each topic, write notes, then mark it completed.`}
          topics={learn}
        />
        <DayColumn
          heading={`${weekdayLabel(plan.practice_day.weekday)} · Practice`}
          subheading={`${formatDay(plan.practice_day.date)}: revise weak spots, clear your reviews, then test yourself.`}
          topics={practice}
        >
          <ol className="space-y-2" aria-label="Practice checklist">
            <ChecklistItem done={dueReviews === 0} title="Clear your review queue">
              {dueReviews > 0 ? (
                <>
                  {dueReviews} cards due.{' '}
                  <Link to="/review" className="font-semibold underline">
                    Start reviewing
                  </Link>
                </>
              ) : (
                'Nothing due right now.'
              )}
            </ChecklistItem>
            <ChecklistItem done={!!plan.assessment && !running} title="Weekly assessment">
              {plan.assessment && !running ? (
                <>
                  {plan.assessment.percentage !== null ? `${plan.assessment.percentage}% · ` : 'Waiting for your grading · '}
                  <Link to={`/quizzes/attempts/${plan.assessment.attempt_id}`} className="font-semibold underline">
                    See results
                  </Link>
                </>
              ) : (
                <>20 questions from this week's topics, 30 minutes. {questions === 0 && 'Add questions to the topics first.'}</>
              )}
              {active && (
                <div className="mt-2">
                  <Button variant={plan.assessment && !running ? 'secondary' : 'primary'} onClick={startAssessment} loading={assessment.isPending} disabled={questions === 0}>
                    {running ? 'Continue assessment' : plan.assessment ? 'Retake assessment' : 'Start assessment'}
                  </Button>
                </div>
              )}
            </ChecklistItem>
            <ChecklistItem done={!active} title="Finish the week">
              Get your report, weak topics and recommendations for next weekend.
            </ChecklistItem>
          </ol>
        </DayColumn>
      </div>

      <ConfirmDialog
        open={confirm === 'finish'}
        title="Finish this week?"
        message="Your report is written from what you completed and scored. Unfinished topics come first in your next plan when you choose their path again."
        confirmLabel="Finish week"
        confirmVariant="primary"
        loading={complete.isPending}
        onClose={() => setConfirm(null)}
        onConfirm={finish}
      />
      <ConfirmDialog
        open={confirm === 'discard'}
        title="Re-plan this week?"
        message="This plan is removed so you can choose other focus paths. Your topic progress and quiz results are kept."
        confirmLabel="Remove plan"
        loading={discard.isPending}
        onClose={() => setConfirm(null)}
        onConfirm={() => discard.mutate(plan.id, { onSuccess: () => { setConfirm(null); navigate('/weekend') } })}
      />
    </div>
  )
}
