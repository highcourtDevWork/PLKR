import { useEffect, useRef } from 'react'
import { Link, useParams } from 'react-router'
import { Button } from '@/components/ui/Button'
import { Alert, ErrorState } from '@/components/ui/states'
import { AiOffHint } from '@/features/ai/components/AiGate'
import { toApiError } from '@/lib/errors'
import { InterviewReportView } from '../components/InterviewReportView'
import { InterviewRoom } from '../components/InterviewRoom'
import { useBuildReport, useSession } from '../hooks/useInterviews'
import type { InterviewSession } from '../types'

/** An ended interview whose report isn't written yet: asks for it once, with a retry after a failure. */
function PendingReport({ session }: { session: InterviewSession }) {
  const report = useBuildReport()
  const asked = useRef(false)
  useEffect(() => {
    if (!asked.current) {
      asked.current = true
      report.mutate(session.id)
    }
  }, [report, session.id])

  return (
    <div className="space-y-3 rounded-2xl border-[1.5px] border-slate-300 p-6 text-center dark:border-slate-800">
      {report.isError ? (
        <>
          <Alert>{toApiError(report.error).message}</Alert>
          <Button onClick={() => report.mutate(session.id)} loading={report.isPending}>
            Try again
          </Button>
          <AiOffHint />
        </>
      ) : (
        <p className="text-sm text-slate-600 dark:text-slate-300" role="status">
          The interviewer is writing your report…
        </p>
      )}
    </div>
  )
}

export default function InterviewSessionPage() {
  const id = Number(useParams().sessionId)
  const { data: session, isPending, isError, error, refetch } = useSession(id)

  return (
    <div className="space-y-5">
      <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <Link to="/interviews" className="hover:text-indigo-600">
          Interviews
        </Link>
      </nav>
      {isPending ? (
        <div className="h-64 animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : session.status === 'in_progress' ? (
        <InterviewRoom session={session} />
      ) : (
        <>
          <h1 className="text-2xl font-extrabold tracking-tight">
            {session.track_label} · <span className="capitalize">{session.seniority}</span> interview
          </h1>
          {session.status === 'evaluating' ? <PendingReport session={session} /> : <InterviewReportView session={session} />}
        </>
      )}
    </div>
  )
}
