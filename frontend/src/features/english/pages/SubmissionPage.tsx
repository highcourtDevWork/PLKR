import { Link, useParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Alert, Card, ErrorState } from '@/components/ui/states'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { toApiError } from '@/lib/errors'
import { FeedbackView } from '../components/FeedbackView'
import { useRequestFeedback, useSubmission } from '../hooks/useEnglish'
import { PRACTICE_KINDS } from '../types'

/** /english/submissions/:submissionId: a saved text and its feedback. */
export default function SubmissionPage() {
  const id = Number(useParams().submissionId)
  const { data: submission, isPending, isError, error, refetch } = useSubmission(id)
  const feedback = useRequestFeedback()

  if (isPending) return <div className="h-64 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={toApiError(error).status === 404 ? 'This text does not exist.' : error.message} onRetry={() => void refetch()} />

  const kind = PRACTICE_KINDS.find((k) => k.value === submission.kind)
  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <Link to={`/english/practice/${submission.kind}`} className="text-sm font-semibold hover:underline">
          ← More {kind?.label.toLowerCase()}
        </Link>
        <h1 className="text-3xl font-extrabold tracking-tight">{submission.prompt?.title ?? 'My own text'}</h1>
      </header>
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card title="Your text">
          <div className="space-y-3">
            {submission.is_spoken && <Badge>Spoken</Badge>}
            <p className="text-sm leading-relaxed whitespace-pre-wrap">{submission.response_text}</p>
          </div>
        </Card>
        {submission.feedback ? (
          <FeedbackView feedback={submission.feedback} score={submission.score} />
        ) : (
          <Card title="Feedback">
            <div className="space-y-3">
              <p className="text-sm">Your text is saved. It has no feedback yet.</p>
              {feedback.isError && <Alert>{toApiError(feedback.error).message}</Alert>}
              <AiButton loading={feedback.isPending} onClick={() => feedback.mutate(submission.id)}>
                Get feedback ✦
              </AiButton>
              <AiOffHint />
            </div>
          </Card>
        )}
      </div>
    </div>
  )
}
