import { lazy, Suspense, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, EmptyState, ErrorState } from '@/components/ui/states'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { ExplainModal } from '@/features/ai/components/ExplainModal'
import { GenerateModal } from '@/features/ai/components/GenerateModal'
import { GenerationStatus } from '@/features/ai/components/GenerationStatus'
import { Markdown } from '@/features/notes/components/Markdown'
import { NoteList } from '@/features/notes/components/NoteList'
import { useNotes } from '@/features/notes/hooks/useNotes'
import { QuestionList } from '@/features/questions/components/QuestionList'
import { useQuestions } from '@/features/questions/hooks/useQuestions'
import { useStartAttempt } from '@/features/quizzes/hooks/useQuizzes'
import { FlashcardList } from '@/features/revision/components/FlashcardList'
import { useFlashcards } from '@/features/revision/hooks/useRevision'
import { toApiError } from '@/lib/errors'
import { LevelBadge, StatusDot } from '../components/badges'
import { ResourceFormModal, TopicFormModal } from '../components/forms'
import { IconButton } from '../components/IconButton'
import { CourseTree } from '../components/CourseTree'
import { moduleLessons } from '../lessons'
import { LessonLayout } from '../components/LessonLayout'
import { useDeleteResource, usePath, useResources, useSetTopicStatus, useTopic } from '../hooks/useLearningPaths'
import { RESOURCE_TYPES, STATUSES, type LearningResource, type TopicDetail } from '../types'

const TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'notes', label: 'Notes' },
  { key: 'resources', label: 'Resources' },
  { key: 'flashcards', label: 'Flashcards' },
  { key: 'questions', label: 'Questions' },
  { key: 'diagram', label: 'Diagram' },
  { key: 'code', label: 'Code' },
] as const

// Loaded on demand: they bring the diagram renderer, the code editor and the code runners.
const DiagramTab = lazy(() => import('@/features/workspace/components/DiagramTab'))
const CodeTab = lazy(() => import('@/features/workspace/components/CodeTab'))

function StatusControl({ topic }: { topic: TopicDetail }) {
  const setStatus = useSetTopicStatus()
  return (
    <div className="flex flex-col gap-1.5" role="radiogroup" aria-label="Your status">
      {STATUSES.map((s) => {
        const active = topic.progress.status === s.value
        return (
          <button
            key={s.value}
            type="button"
            role="radio"
            aria-checked={active}
            disabled={setStatus.isPending}
            onClick={() => !active && setStatus.mutate({ id: topic.id, status: s.value })}
            className={`flex items-center gap-2 rounded-lg border-2 px-3 py-1.5 text-sm font-semibold ${
              active
                ? 'border-slate-900 bg-indigo-200 text-slate-900 shadow-hard-sm dark:border-black'
                : 'border-slate-200 hover:border-slate-900 dark:border-slate-800 dark:hover:border-slate-500'
            }`}
          >
            {!active && (
              <span aria-hidden="true">
                <StatusDot status={s.value} />
              </span>
            )}
            {s.label}
          </button>
        )
      })}
    </div>
  )
}

function Overview({ topic, onEdit }: { topic: TopicDetail; onEdit: () => void }) {
  return (
    <div className="space-y-6">
      <section className="rounded-xl border-[1.5px] border-slate-300 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div className="flex items-start justify-between gap-4">
          <h2 className="font-semibold">Summary</h2>
          {topic.can_edit && (
            <Button variant="ghost" onClick={onEdit}>
              Edit
            </Button>
          )}
        </div>
        {topic.summary ? (
          <div className="mt-2 text-sm">
            <Markdown>{topic.summary}</Markdown>
          </div>
        ) : (
          <p className="mt-2 text-sm text-slate-400">No summary yet.</p>
        )}
        {topic.estimated_minutes && <p className="mt-3 text-xs text-slate-500">Estimated time: {topic.estimated_minutes} min</p>}
      </section>

      {topic.subtopics.length > 0 && (
        <section className="rounded-xl border-[1.5px] border-slate-300 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
          <h2 className="font-semibold">Subtopics</h2>
          <ul className="mt-3 space-y-1">
            {topic.subtopics.map((sub) => (
              <li key={sub.id} className="flex items-center gap-3">
                <StatusDot status={sub.progress?.status ?? 'not_started'} />
                <Link to={`/topics/${sub.id}`} className="text-sm hover:text-indigo-600 dark:hover:text-indigo-400">
                  {sub.title}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  )
}

/** The user's own notes on this topic (newest first, one page). */
function Notes({ topicId }: { topicId: number }) {
  const navigate = useNavigate()
  const { data, isPending, isError, error, refetch } = useNotes({ topic_id: topicId })
  const newNote = () => navigate(`/notes/new?topic_id=${topicId}`)

  if (isPending) return <div className="h-24 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  if (data.data.length === 0) {
    return (
      <EmptyState
        title="No notes on this topic yet"
        description="Explain it in your own words, save examples and the mistakes you made. Only you can see your notes."
        action={<Button onClick={newNote}>Write a note</Button>}
      />
    )
  }

  return (
    <div className="space-y-4">
      <NoteList notes={data.data} showTopic={false} />
      <div className="flex flex-wrap items-center gap-4">
        <Button variant="secondary" onClick={newNote}>
          + New note
        </Button>
        {data.meta.total > data.data.length && (
          <span className="text-sm text-slate-500">
            Showing the {data.data.length} most recent of {data.meta.total} notes.
          </span>
        )}
      </div>
    </div>
  )
}

/** Own and built-in questions on this topic (newest first, one page). */
function Questions({ topicId }: { topicId: number }) {
  const navigate = useNavigate()
  const { data, isPending, isError, error, refetch } = useQuestions({ topic_id: topicId })
  const start = useStartAttempt()
  const newQuestion = () => navigate(`/questions/new?topic_id=${topicId}`)
  const quizMe = () =>
    start.mutate(
      { scope_type: 'topic', scope_id: topicId, mode: 'practice', question_count: 10, time_limit_seconds: null, difficulty_min: null, difficulty_max: null, types: null },
      { onSuccess: (attempt) => navigate(`/quizzes/attempts/${attempt.id}`) },
    )

  if (isPending) return <div className="h-24 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  if (data.data.length === 0) {
    return (
      <EmptyState
        title="No questions on this topic yet"
        description="Write questions to test yourself on this topic. They're used in quizzes."
        action={<Button onClick={newQuestion}>Write a question</Button>}
      />
    )
  }

  return (
    <div className="space-y-4">
      {start.isError && <Alert>{toApiError(start.error).errors.scope_id?.[0] ?? toApiError(start.error).message}</Alert>}
      <QuestionList questions={data.data} showTopic={false} />
      <div className="flex flex-wrap items-center gap-4">
        <Button onClick={quizMe} loading={start.isPending}>
          Quiz me
        </Button>
        <Button variant="secondary" onClick={newQuestion}>
          + New question
        </Button>
        {data.meta.total > data.data.length && (
          <span className="text-sm text-slate-500">
            Showing the {data.data.length} newest of {data.meta.total} questions.
          </span>
        )}
      </div>
    </div>
  )
}

/** Own and built-in flashcards on this topic (newest first, one page). */
function Flashcards({ topicId }: { topicId: number }) {
  const navigate = useNavigate()
  const { data, isPending, isError, error, refetch } = useFlashcards({ topic_id: topicId })
  const newCard = () => navigate(`/flashcards/new?topic_id=${topicId}`)

  if (isPending) return <div className="h-24 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  if (data.data.length === 0) {
    return (
      <EmptyState
        title="No flashcards on this topic yet"
        description="Write cards for the facts you want to remember. They're scheduled for spaced repetition."
        action={<Button onClick={newCard}>Write a flashcard</Button>}
      />
    )
  }

  return (
    <div className="space-y-4">
      <FlashcardList cards={data.data} showTopic={false} />
      <div className="flex flex-wrap items-center gap-4">
        <Button onClick={() => navigate(`/review?topic_id=${topicId}`)}>Review this topic</Button>
        <Button variant="secondary" onClick={newCard}>
          + New flashcard
        </Button>
        {data.meta.total > data.data.length && (
          <span className="text-sm text-slate-500">
            Showing the {data.data.length} newest of {data.meta.total} cards.
          </span>
        )}
      </div>
    </div>
  )
}

function Resources({ topicId }: { topicId: number }) {
  const { data: resources, isPending, isError, error, refetch } = useResources(topicId)
  const remove = useDeleteResource()
  const [editing, setEditing] = useState<LearningResource | 'new' | null>(null)
  const [deleting, setDeleting] = useState<LearningResource | null>(null)

  if (isPending) return <div className="h-24 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  return (
    <div className="space-y-4">
      {resources.length === 0 ? (
        <EmptyState
          title="No resources yet"
          description="Save the articles, videos and docs you learn this topic from. Only you can see them."
          action={<Button onClick={() => setEditing('new')}>Add a resource</Button>}
        />
      ) : (
        <>
          <ul className="divide-y divide-slate-200 rounded-xl border-[1.5px] border-slate-300 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            {resources.map((r) => (
              <li key={r.id} className="group flex items-start gap-3 p-4">
                <Badge tone="indigo">{RESOURCE_TYPES.find((t) => t.value === r.type)?.label}</Badge>
                <div className="min-w-0 flex-1">
                  <a href={r.url} target="_blank" rel="noopener noreferrer" className="font-medium hover:text-indigo-600 dark:hover:text-indigo-400">
                    {r.title} <span aria-hidden="true">↗</span>
                  </a>
                  <p className="truncate text-xs text-slate-500">{r.url}</p>
                  {r.description && <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">{r.description}</p>}
                </div>
                <div className="flex shrink-0 gap-0.5 sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100">
                  <IconButton label="Edit resource" onClick={() => setEditing(r)}>
                    ✎
                  </IconButton>
                  <IconButton label="Delete resource" onClick={() => setDeleting(r)}>
                    ✕
                  </IconButton>
                </div>
              </li>
            ))}
          </ul>
          <Button variant="secondary" onClick={() => setEditing('new')}>
            + Add resource
          </Button>
        </>
      )}

      {editing && <ResourceFormModal topicId={topicId} resource={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
      <ConfirmDialog
        open={!!deleting}
        title="Delete resource?"
        message={deleting && `“${deleting.title}” will be removed from this topic.`}
        loading={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) })}
      />
    </div>
  )
}

export default function TopicPage() {
  const topicId = Number(useParams().topicId)
  const { data: topic, isPending, isError, error, refetch } = useTopic(topicId)
  const [params, setParams] = useSearchParams()
  const tabParam = params.get('tab')
  const tab = TABS.find((t) => t.key === tabParam)?.key ?? 'overview'
  const [editing, setEditing] = useState(false)
  const navigate = useNavigate()
  const [aiDialog, setAiDialog] = useState<'explain' | 'generate' | null>(null)
  // Generations started on this page, newest first; each polls until it finishes.
  const [generations, setGenerations] = useState<number[]>([])
  const pathId = topic?.breadcrumb.learning_path.id ?? 0
  const { data: tree, isPending: treePending } = usePath(pathId, pathId > 0)

  if (isPending) {
    return (
      <div className="space-y-4" aria-busy="true">
        <div className="h-4 w-1/2 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
        <div className="h-8 w-1/3 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />
        <div className="h-32 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
      </div>
    )
  }
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />

  const { breadcrumb } = topic
  // Position of this topic in its module, for "Lesson k of n" and the previous/next links.
  const treeModuleIndex = tree?.modules.findIndex((m) => m.id === topic.module_id) ?? -1
  const lessons = tree && treeModuleIndex >= 0 ? moduleLessons(tree.modules[treeModuleIndex]) : []
  const lessonIndex = lessons.findIndex((t) => t.id === topic.id)
  const allLessons = tree ? tree.modules.flatMap(moduleLessons) : []
  const overallIndex = allLessons.findIndex((t) => t.id === topic.id)
  const prev = overallIndex > 0 ? allLessons[overallIndex - 1] : undefined
  const next = overallIndex >= 0 ? allLessons[overallIndex + 1] : undefined
  const sideHeading = 'mb-2 text-xs font-bold tracking-widest text-slate-500 uppercase'

  return (
    <LessonLayout
      outline={
        tree ? (
          <CourseTree key={`${tree.id}-${topic.module_id}`}path={tree} activeTopicId={topic.id} />
        ) : (
          <div className="space-y-2" aria-busy={treePending}>
            {treePending ? (
              [1, 2, 3, 4].map((i) => <div key={i} className="h-6 animate-pulse rounded bg-slate-200 dark:bg-slate-800" />)
            ) : (
              <Link to={`/paths/${breadcrumb.learning_path.id}`} className="text-sm font-semibold hover:underline">
                ← {breadcrumb.learning_path.title}
              </Link>
            )}
          </div>
        )
      }
      aside={
        <div className="space-y-6">
          <section>
            <h2 className={sideHeading}>Your status</h2>
            <StatusControl topic={topic} />
          </section>
          <section>
            <h2 className={sideHeading}>Practice</h2>
            <div className="flex flex-col gap-2">
              <Link
                to={`/review?topic_id=${topic.id}`}
                className="rounded-lg border-2 border-slate-900 bg-indigo-200 px-3 py-1.5 text-center text-sm font-semibold text-slate-900 shadow-hard-sm hover:shadow-hard dark:border-black"
              >
                Review this topic
              </Link>
            </div>
          </section>
          <section className="rounded-xl border-[1.5px] border-violet-300 bg-violet-100 p-4 text-slate-900 dark:border-violet-400 dark:bg-violet-200">
            <h2 className="mb-2 text-xs font-bold tracking-widest uppercase">✦ AI tutor</h2>
            <div className="flex flex-col gap-2">
              <AiButton variant="secondary" onClick={() => setAiDialog('explain')}>
                Explain ✦
              </AiButton>
              <AiButton variant="secondary" onClick={() => setAiDialog('generate')}>
                Generate ✦
              </AiButton>
              <AiButton variant="ghost" onClick={() => navigate(`/assistant?topic_id=${topic.id}`)}>
                Ask the assistant
              </AiButton>
              <AiOffHint />
            </div>
          </section>
          {(prev || next) && (
            <div className="flex gap-2">
              {prev && (
                <Link to={`/topics/${prev.id}`} title={prev.title} className="flex-1 rounded-lg border-2 border-slate-900 bg-white px-3 py-1.5 text-center text-sm font-semibold text-slate-900 shadow-hard-sm hover:shadow-hard dark:border-black">
                  ← Previous
                </Link>
              )}
              {next && (
                <Link to={`/topics/${next.id}`} title={next.title} className="flex-1 rounded-lg border-2 border-slate-900 bg-white px-3 py-1.5 text-center text-sm font-semibold text-slate-900 shadow-hard-sm hover:shadow-hard dark:border-black">
                  Next →
                </Link>
              )}
            </div>
          )}
        </div>
      }
    >
      <div className="space-y-6">
        <nav className="flex flex-wrap gap-1.5 text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
          <Link to="/paths" className="hover:text-indigo-600">
            Learning paths
          </Link>
          <span>/</span>
          <Link to={`/paths/${breadcrumb.learning_path.id}`} className="hover:text-indigo-600">
            {breadcrumb.learning_path.title}
          </Link>
          <span>/</span>
          <span>
            {treeModuleIndex >= 0 && `${String(treeModuleIndex + 1).padStart(2, '0')}. `}
            {breadcrumb.module.title}
          </span>
          {breadcrumb.parent && (
            <>
              <span>/</span>
              <Link to={`/topics/${breadcrumb.parent.id}`} className="hover:text-indigo-600">
                {breadcrumb.parent.title}
              </Link>
            </>
          )}
          {lessonIndex >= 0 && (
            <>
              <span>/</span>
              <span>
                Lesson {lessonIndex + 1} of {lessons.length}
              </span>
            </>
          )}
        </nav>

        <header className="flex flex-wrap items-start justify-between gap-4">
          <h1 className="text-3xl font-extrabold tracking-tight sm:text-4xl">{topic.title}</h1>
          <div className="flex flex-wrap items-center gap-2">
            {topic.estimated_minutes && <Badge tone="amber">◷ {topic.estimated_minutes} min</Badge>}
            <LevelBadge level={topic.level} />
            {topic.subtopics.length > 0 && <Badge tone="violet">☰ {topic.subtopics.length} subtopics</Badge>}
            {topic.is_system && <Badge>Built-in</Badge>}
          </div>
        </header>

        {generations.length > 0 && (
          <div className="space-y-2">
            {generations.map((id) => (
              <GenerationStatus key={id} id={id} onDismiss={() => setGenerations((list) => list.filter((g) => g !== id))} />
            ))}
          </div>
        )}

        <div role="tablist" aria-label="Topic sections">
          <div className="flex gap-2 overflow-x-auto pb-1">
            {TABS.map((t) => {
              const active = tab === t.key
              return (
                <button
                  key={t.key}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  onClick={() => setParams(t.key === 'overview' ? {} : { tab: t.key }, { replace: true })}
                  className={`rounded-lg border-2 px-3 py-1.5 text-sm font-semibold whitespace-nowrap ${
                    active
                      ? 'border-slate-900 bg-slate-900 text-white dark:border-black dark:bg-slate-100 dark:text-slate-900'
                      : 'border-slate-200 text-slate-600 hover:border-slate-900 dark:border-slate-800 dark:text-slate-300 dark:hover:border-slate-500'
                  }`}
                >
                  {t.label}
                  {t.key === 'resources' && topic.resources_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.resources_count}</span>}
                  {t.key === 'notes' && topic.notes_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.notes_count}</span>}
                  {t.key === 'questions' && topic.questions_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.questions_count}</span>}
                  {t.key === 'flashcards' && topic.flashcards_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.flashcards_count}</span>}
                  {t.key === 'diagram' && topic.diagrams_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.diagrams_count}</span>}
                  {t.key === 'code' && topic.code_solutions_count > 0 && <span className="ml-1.5 text-xs text-slate-400">{topic.code_solutions_count}</span>}
                </button>
              )
            })}
          </div>
        </div>

        <div role="tabpanel">
          {tab === 'resources' ? (
            <Resources topicId={topic.id} />
          ) : tab === 'notes' ? (
            <Notes topicId={topic.id} />
          ) : tab === 'questions' ? (
            <Questions topicId={topic.id} />
          ) : tab === 'flashcards' ? (
            <Flashcards topicId={topic.id} />
          ) : tab === 'diagram' || tab === 'code' ? (
            <Suspense fallback={<div className="h-64 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />}>
              {tab === 'diagram' ? <DiagramTab key={topic.id} topicId={topic.id} topicTitle={topic.title} /> : <CodeTab key={topic.id} topicId={topic.id} />}
            </Suspense>
          ) : (
            <Overview topic={topic} onEdit={() => setEditing(true)} />
          )}
        </div>

        {aiDialog === 'explain' && <ExplainModal topic={topic} onClose={() => setAiDialog(null)} />}
        {aiDialog === 'generate' && (
          <GenerateModal topic={topic} onStarted={(g) => setGenerations((list) => [g.id, ...list])} onClose={() => setAiDialog(null)} />
        )}
        {editing && <TopicFormModal moduleId={topic.module_id} topic={topic} onClose={() => setEditing(false)} />}
      </div>
    </LessonLayout>
  )
}
