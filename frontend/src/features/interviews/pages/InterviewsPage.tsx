import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, Card, EmptyState, ErrorState } from '@/components/ui/states'
import { useAiStatus } from '@/features/ai/hooks/useAi'
import { toApiError } from '@/lib/errors'
import { StartInterviewForm } from '../components/StartInterviewForm'
import { useDeleteProfile, useProfiles, useSessions, useStartSession } from '../hooks/useInterviews'
import type { InterviewProfile, InterviewSession } from '../types'

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })
const dayFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' })

function daysUntil(date: string): number {
  const today = new Date()
  const target = new Date(`${date}T00:00:00`)
  return Math.round((target.getTime() - new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime()) / 86400000)
}

function Profiles() {
  const navigate = useNavigate()
  const { configured } = useAiStatus()
  const { data: profiles, isPending, isError, error, refetch } = useProfiles()
  const start = useStartSession()
  const remove = useDeleteProfile()
  const [deleting, setDeleting] = useState<InterviewProfile | null>(null)

  if (isPending) return <div className="h-24 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (profiles.length === 0) {
    return <p className="text-sm text-slate-500">No saved profiles. Tick “Save as a profile” when you start, e.g. with the date of a real interview.</p>
  }

  return (
    <div className="space-y-2">
      {start.isError && <Alert>{toApiError(start.error).message}</Alert>}
      <ul className="space-y-2">
        {profiles.map((p) => {
          const days = p.target_date ? daysUntil(p.target_date) : null
          return (
            <li key={p.id} className="flex flex-wrap items-center gap-2 rounded-xl border-[1.5px] border-slate-300 p-3 dark:border-slate-800">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{p.name}</p>
                <p className="text-xs text-slate-500">
                  {p.track_label} · <span className="capitalize">{p.seniority}</span> · {p.settings.question_count} questions · {p.settings.duration_minutes} min
                  {p.sessions_count ? ` · practised ${p.sessions_count}×` : ''}
                </p>
              </div>
              {p.target_date && days !== null && (
                <Badge tone={days < 0 ? 'slate' : days <= 7 ? 'rose' : 'amber'}>
                  {days < 0 ? `was ${dayFormat.format(new Date(`${p.target_date}T00:00:00Z`))}` : days === 0 ? 'today' : `in ${days} day${days === 1 ? '' : 's'}`}
                </Badge>
              )}
              <Button
                variant="secondary"
                disabled={!configured}
                loading={start.isPending && start.variables && 'profile_id' in start.variables && start.variables.profile_id === p.id}
                onClick={() => start.mutate({ profile_id: p.id }, { onSuccess: (s) => navigate(`/interviews/sessions/${s.id}`) })}
              >
                Start
              </Button>
              <Button variant="ghost" onClick={() => setDeleting(p)} aria-label={`Delete ${p.name}`}>
                ✕
              </Button>
            </li>
          )
        })}
      </ul>
      <ConfirmDialog
        open={deleting !== null}
        title="Delete profile?"
        message={deleting && `“${deleting.name}” will be deleted. Its past interviews stay in your history.`}
        loading={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) })}
      />
    </div>
  )
}

function statusBadge(s: InterviewSession) {
  if (s.status === 'in_progress') return <Badge tone="indigo">In progress</Badge>
  if (s.status === 'evaluating') return <Badge tone="amber">Report pending</Badge>
  const score = s.overall_score === null ? null : Math.round(s.overall_score)
  return <Badge tone={score === null ? 'slate' : score >= 70 ? 'emerald' : score >= 50 ? 'amber' : 'rose'}>{score === null ? 'No answers' : `${score}/100`}</Badge>
}

function History() {
  const [page, setPage] = useState(1)
  const { data, isPending, isError, error, refetch, isPlaceholderData } = useSessions(page)

  if (isPending) return <div className="h-32 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (data.data.length === 0) return <EmptyState title="No interviews yet" description="Start your first mock interview above." />

  return (
    <div className={`space-y-3 ${isPlaceholderData ? 'opacity-60' : ''}`}>
      <ul className="divide-y divide-slate-200 rounded-xl border-[1.5px] border-slate-300 dark:divide-slate-800 dark:border-slate-800">
        {data.data.map((s) => (
          <li key={s.id} className="flex flex-wrap items-center gap-3 p-3">
            <Link to={`/interviews/sessions/${s.id}`} className="min-w-0 flex-1 font-semibold hover:underline">
              {s.track_label} · <span className="capitalize">{s.seniority}</span>
              {s.profile && <span className="font-normal text-slate-500"> · {s.profile.name}</span>}
            </Link>
            <span className="text-xs text-slate-500">{dateFormat.format(new Date(s.started_at))}</span>
            {statusBadge(s)}
          </li>
        ))}
      </ul>
      {data.meta.last_page > 1 && (
        <div className="flex items-center gap-3">
          <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            Newer
          </Button>
          <span className="text-sm text-slate-500">
            Page {data.meta.current_page} of {data.meta.last_page}
          </span>
          <Button variant="secondary" disabled={page >= data.meta.last_page} onClick={() => setPage((p) => p + 1)}>
            Older
          </Button>
        </div>
      )}
    </div>
  )
}

/** Interview prep: start a mock interview, upcoming real interviews, and past sessions. */
export default function InterviewsPage() {
  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <p className="text-xs font-bold tracking-widest text-slate-500 uppercase">Interview prep</p>
        <h1 className="text-3xl font-extrabold tracking-tight">Mock interviews</h1>
        <p className="text-sm text-slate-600 dark:text-slate-300">An AI interviewer asks questions from your topics, follows up on your answers, and gives you a report with weak topics to revise.</p>
      </header>
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_420px]">
        <Card title="Start an interview">
          <StartInterviewForm />
        </Card>
        <Card title="Upcoming & saved" description="Profiles you saved, real interview dates first.">
          <Profiles />
        </Card>
      </div>
      <section className="space-y-3">
        <h2 className="text-lg font-bold">Past interviews</h2>
        <History />
      </section>
    </div>
  )
}
