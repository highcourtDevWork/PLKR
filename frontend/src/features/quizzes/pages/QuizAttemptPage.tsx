import { useParams } from 'react-router'
import { ErrorState } from '@/components/ui/states'
import { QuizPlayer } from '../components/QuizPlayer'
import { QuizResults } from '../components/QuizResults'
import { useAttempt } from '../hooks/useQuizzes'

/** /quizzes/attempts/:attemptId: the player while in progress, the results afterwards. */
export default function QuizAttemptPage() {
  const id = Number(useParams().attemptId)
  const { data: attempt, isPending, isError, error, refetch } = useAttempt(id)

  if (isPending) {
    return (
      <div className="space-y-4" aria-busy="true">
        <div className="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
        <div className="h-64 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
      </div>
    )
  }
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  return attempt.status === 'in_progress' ? <QuizPlayer key={attempt.id} attempt={attempt} /> : <QuizResults attempt={attempt} />
}
