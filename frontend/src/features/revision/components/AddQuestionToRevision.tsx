import { Button } from '@/components/ui/Button'
import { toApiError } from '@/lib/errors'
import { useEnrollQuestion } from '../hooks/useRevision'

/**
 * "Add to revision" for one question. The question resource doesn't say whether it is already enrolled,
 * so the button learns it from the answer (201 added, 200 already there). Only approved questions qualify.
 */
export function AddQuestionToRevision({ questionId, approved }: { questionId: number; approved: boolean }) {
  const enroll = useEnrollQuestion()
  const error = enroll.isError ? toApiError(enroll.error) : null

  if (enroll.isSuccess) {
    return (
      <span className="text-sm text-emerald-700 dark:text-emerald-400" role="status">
        ✓ {enroll.data.created ? 'Added to revision' : 'In revision'}
      </span>
    )
  }

  return (
    <span className="inline-flex items-center gap-2">
      <Button
        variant="secondary"
        loading={enroll.isPending}
        disabled={!approved}
        title={approved ? 'Schedule this question for spaced repetition' : 'Only approved questions can be added to revision'}
        onClick={() => enroll.mutate(questionId)}
      >
        Add to revision
      </Button>
      {error && (
        <span className="text-xs text-red-600 dark:text-red-400" role="alert">
          {error.errors.question?.[0] ?? error.message}
        </span>
      )}
    </span>
  )
}
