import { Button } from '@/components/ui/Button'
import { toApiError } from '@/lib/errors'
import { useEnroll } from '../hooks/useRevision'

/** Adds a set of questions (e.g. a quiz's wrong answers) to revision in one request, and reports the counts. */
export function EnrollQuestionsButton({ questionIds, label }: { questionIds: number[]; label: string }) {
  const enroll = useEnroll()
  const error = enroll.isError ? toApiError(enroll.error) : null

  return (
    <span className="inline-flex flex-wrap items-center gap-2">
      <Button
        variant="secondary"
        loading={enroll.isPending}
        disabled={questionIds.length === 0 || enroll.isSuccess}
        onClick={() => enroll.mutate({ question_ids: questionIds })}
      >
        {label}
      </Button>
      {enroll.isSuccess && (
        <span className="text-sm text-emerald-700 dark:text-emerald-400" role="status">
          ✓ Added {enroll.data.enrolled} to revision
          {enroll.data.already_enrolled > 0 && ` (${enroll.data.already_enrolled} already there)`}
        </span>
      )}
      {error && (
        <span className="text-sm text-red-600 dark:text-red-400" role="alert">
          {error.errors.question_ids?.[0] ?? error.message}
        </span>
      )}
    </span>
  )
}
