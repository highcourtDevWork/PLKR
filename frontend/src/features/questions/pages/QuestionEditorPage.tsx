import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { Controller, useFieldArray, useForm, useWatch } from 'react-hook-form'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { SelectField, TextareaField, TextField } from '@/components/ui/fields'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, ErrorState } from '@/components/ui/states'
import { IconButton } from '@/features/learning-paths/components/IconButton'
import { useTopic } from '@/features/learning-paths/hooks/useLearningPaths'
import { MarkdownEditor } from '@/features/notes/components/MarkdownEditor'
import { TagPicker } from '@/features/notes/components/TagPicker'
import { TopicPicker, type PickedTopic } from '@/features/notes/components/TopicPicker'
import { AddQuestionToRevision } from '@/features/revision/components/AddQuestionToRevision'
import { applyServerErrors } from '@/lib/errors'
import { OptionsEditor } from '../components/OptionsEditor'
import { QuestionDetail } from '../components/QuestionDetail'
import { useCreateQuestion, useDeleteQuestion, useQuestion, useUpdateQuestion } from '../hooks/useQuestions'
import { questionSchema, type QuestionInput, type QuestionPayload } from '../schemas'
import { DIFFICULTIES, hasOptions, QUESTION_CATEGORIES, QUESTION_TYPES, type Question, type QuestionType } from '../types'

const blankOption = () => ({ body: '', is_correct: false, explanation: '' })

/** Options a question starts with after its type changes. Text already typed into the options is kept. */
function optionsForType(type: QuestionType, current: QuestionInput['options']): QuestionInput['options'] {
  if (!hasOptions(type)) return []
  if (type === 'true_false') {
    return [
      { body: 'True', is_correct: true, explanation: '' },
      { body: 'False', is_correct: false, explanation: '' },
    ]
  }
  const kept = current.filter((o) => o.body !== 'True' && o.body !== 'False')
  return kept.length >= 2 ? kept : [...kept, ...Array.from({ length: 2 - kept.length }, blankOption)]
}

function toInput(q?: Question, topicId?: number | null): QuestionInput {
  return {
    topic_id: q?.topic_id ?? topicId ?? null,
    type: q?.type ?? 'single_choice',
    category: q?.category ?? 'concept',
    difficulty: q?.difficulty ?? 2,
    stem: q?.stem ?? '',
    expected_answer: q?.expected_answer ?? '',
    explanation: q?.explanation ?? '',
    references: q?.references ?? [],
    code_language: q?.code_language ?? '',
    starter_code: q?.starter_code ?? '',
    status: q?.status ?? 'approved',
    options: q?.options?.map((o) => ({ body: o.body, is_correct: o.is_correct, explanation: o.explanation ?? '' })) ?? [blankOption(), blankOption()],
    tag_ids: q?.tags.map((t) => t.id) ?? [],
  }
}

function QuestionForm({ question, initialTopic = null }: { question?: Question; initialTopic?: PickedTopic | null }) {
  const navigate = useNavigate()
  const create = useCreateQuestion()
  const update = useUpdateQuestion()
  const remove = useDeleteQuestion()
  const [topic, setTopic] = useState<PickedTopic | null>(question?.topic ?? initialTopic)
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState(false)
  const [deleting, setDeleting] = useState(false)

  const form = useForm<QuestionInput, unknown, QuestionPayload>({
    resolver: zodResolver(questionSchema),
    defaultValues: toInput(question, initialTopic?.id),
  })
  const { errors, isDirty } = form.formState
  const type = useWatch({ control: form.control, name: 'type' })
  const references = useFieldArray({ control: form.control, name: 'references' })

  const onSubmit = form.handleSubmit((values) => {
    setError(null)
    const onError = (e: unknown) => setError(applyServerErrors(e, form.setError))
    if (question) {
      // Review states can't be set with PATCH: leave the status out so it stays as it is.
      const { status, ...rest } = values
      const input = status === 'pending_review' || status === 'rejected' ? rest : values
      update.mutate(
        { id: question.id, input },
        {
          onSuccess: (result) => {
            form.reset(toInput(result))
            setSaved(true)
          },
          onError,
        },
      )
    } else {
      create.mutate(values, { onSuccess: (created) => navigate(`/questions/${created.id}`, { replace: true }), onError })
    }
  })

  return (
    <form noValidate className="space-y-6" onSubmit={onSubmit} onChange={() => setSaved(false)}>
      <header className="flex flex-wrap items-center justify-between gap-3">
        <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
          <Link to="/questions" className="hover:text-indigo-600">
            Questions
          </Link>
          <span className="mx-1">/</span>
          <span>{question ? 'Edit question' : 'New question'}</span>
        </nav>
        <div className="flex items-center gap-2">
          <span className="text-xs text-slate-500" role="status">
            {isDirty ? 'Unsaved changes' : saved ? 'Saved' : ''}
          </span>
          {question && <AddQuestionToRevision questionId={question.id} approved={question.status === 'approved'} />}
          {question && (
            <Button variant="ghost" onClick={() => setDeleting(true)}>
              Delete
            </Button>
          )}
          <Button type="submit" loading={create.isPending || update.isPending} disabled={!!question && !isDirty}>
            {question ? 'Save' : 'Create question'}
          </Button>
        </div>
      </header>

      {error && <Alert>{error}</Alert>}
      {question?.status === 'pending_review' && (
        <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-900">
          ✦ AI-generated and awaiting your review. Saving keeps it in the queue unless you change the status.{' '}
          <Link to={question.ai_generation_id ? `/questions/review?generation=${question.ai_generation_id}` : '/questions/review'} className="font-medium underline">
            Back to review
          </Link>
        </p>
      )}

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <SelectField
          label="Answer format"
          {...form.register('type', {
            onChange: (e) => form.setValue('options', optionsForType(e.target.value as QuestionType, form.getValues('options')), { shouldDirty: true }),
          })}
        >
          {QUESTION_TYPES.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </SelectField>
        <SelectField label="Category" {...form.register('category')}>
          {QUESTION_CATEGORIES.map((c) => (
            <option key={c.value} value={c.value}>
              {c.label}
            </option>
          ))}
        </SelectField>
        <SelectField label="Difficulty" {...form.register('difficulty', { valueAsNumber: true })}>
          {DIFFICULTIES.map((d) => (
            <option key={d.value} value={d.value}>
              {d.label}
            </option>
          ))}
        </SelectField>
        <SelectField label="Status" hint="Only approved questions appear in quizzes." {...form.register('status')}>
          {question?.status === 'pending_review' && <option value="pending_review">Awaiting review</option>}
          {question?.status === 'rejected' && <option value="rejected">Rejected</option>}
          <option value="approved">Approved</option>
          <option value="draft">Draft</option>
          <option value="archived">Archived</option>
        </SelectField>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <TopicPicker
          value={topic}
          emptyLabel="No topic chosen"
          removable={false}
          error={errors.topic_id?.message}
          onChange={(t) => {
            setTopic(t)
            form.setValue('topic_id', t?.id ?? null, { shouldDirty: true, shouldValidate: true })
          }}
        />
        <Controller
          control={form.control}
          name="tag_ids"
          render={({ field, fieldState }) => <TagPicker value={field.value} onChange={field.onChange} error={fieldState.error?.message} />}
        />
      </div>

      <Controller
        control={form.control}
        name="stem"
        render={({ field, fieldState }) => (
          <MarkdownEditor label="Question" compact value={field.value} onChange={field.onChange} error={fieldState.error?.message} />
        )}
      />

      {hasOptions(type) && (
        <OptionsEditor
          type={type}
          control={form.control}
          register={form.register}
          setValue={form.setValue}
          error={errors.options?.message ?? errors.options?.root?.message}
        />
      )}

      {type === 'coding' && (
        <div className="grid gap-4 sm:grid-cols-[12rem_1fr]">
          <TextField label="Language" placeholder="php" error={errors.code_language?.message} {...form.register('code_language')} />
          <TextareaField label="Starter code" rows={5} className="font-mono" {...form.register('starter_code')} />
        </div>
      )}

      <TextareaField
        label={hasOptions(type) ? 'Expected answer (optional)' : 'Expected answer'}
        hint="The model answer you compare your own answer against. Markdown."
        rows={hasOptions(type) ? 2 : 6}
        error={errors.expected_answer?.message}
        {...form.register('expected_answer')}
      />
      <TextareaField label="Explanation" hint="Why the answer is right. Shown after a quiz. Markdown." rows={3} {...form.register('explanation')} />

      <fieldset className="space-y-2">
        <legend className="mb-1.5 text-sm font-medium">References</legend>
        {references.fields.map((field, i) => (
          <div key={field.id} className="flex items-start gap-2">
            <div className="grid flex-1 gap-1.5 sm:grid-cols-2">
              <TextField label={`Reference ${i + 1} title`} error={errors.references?.[i]?.title?.message} {...form.register(`references.${i}.title`)} />
              <TextField label={`Reference ${i + 1} link`} type="url" error={errors.references?.[i]?.url?.message} {...form.register(`references.${i}.url`)} />
            </div>
            <IconButton label={`Remove reference ${i + 1}`} onClick={() => references.remove(i)} className="mt-7">
              ✕
            </IconButton>
          </div>
        ))}
        {references.fields.length < 10 && (
          <Button variant="ghost" onClick={() => references.append({ title: '', url: 'https://' })}>
            + Add reference
          </Button>
        )}
      </fieldset>

      {question && (
        <ConfirmDialog
          open={deleting}
          title="Delete question?"
          message="The question will be removed from your bank."
          loading={remove.isPending}
          onClose={() => setDeleting(false)}
          onConfirm={() => remove.mutate(question.id, { onSuccess: () => navigate('/questions', { replace: true }) })}
        />
      )}
    </form>
  )
}

function Skeleton() {
  return (
    <div className="space-y-4" aria-busy="true">
      <div className="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
      <div className="h-80 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
    </div>
  )
}

function ExistingQuestion({ id }: { id: number }) {
  const { data: question, isPending, isError, error, refetch } = useQuestion(id)
  if (isPending) return <Skeleton />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (question.can_edit) return <QuestionForm key={question.id} question={question} />

  return (
    <div className="space-y-6">
      <nav className="text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <Link to="/questions" className="hover:text-indigo-600">
          Questions
        </Link>
        {question.topic && (
          <>
            <span className="mx-1">/</span>
            <Link to={`/topics/${question.topic.id}?tab=questions`} className="hover:text-indigo-600">
              {question.topic.title}
            </Link>
          </>
        )}
      </nav>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {question.is_system && <Badge>Built-in · read-only</Badge>}
        <AddQuestionToRevision questionId={question.id} approved={question.status === 'approved'} />
      </div>
      <QuestionDetail question={question} />
    </div>
  )
}

function NewQuestionForTopic({ topicId }: { topicId: number }) {
  const { data: topic, isPending, isError, error, refetch } = useTopic(topicId)
  if (isPending) return <Skeleton />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  return <QuestionForm initialTopic={{ id: topic.id, title: topic.title }} />
}

export default function QuestionEditorPage() {
  const { questionId } = useParams()
  const [params] = useSearchParams()
  const topicId = Number(params.get('topic_id'))

  if (questionId) return <ExistingQuestion id={Number(questionId)} />
  if (topicId) return <NewQuestionForTopic topicId={topicId} />
  return <QuestionForm />
}
