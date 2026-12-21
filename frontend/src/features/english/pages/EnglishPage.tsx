import { useState } from 'react'
import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Card, EmptyState, ErrorState } from '@/components/ui/states'
import { usePaths } from '@/features/learning-paths/hooks/useLearningPaths'
import { Pager } from '../components/Pager'
import { ScoreBadge } from '../components/ScoreBadge'
import { WordCard } from '../components/WordCard'
import { useDailyWords, useSubmissions } from '../hooks/useEnglish'
import { ENGLISH_PATH_TITLE, PRACTICE_KINDS } from '../types'

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' })
const skeleton = <div className="h-32 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
const tileClass =
  'block rounded-xl border-[1.5px] border-slate-300 bg-white p-4 transition hover:border-slate-900 hover:shadow-hard-sm dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-500'

function DailyWords() {
  const { data, isPending, isError, error, refetch } = useDailyWords()

  if (isPending) return skeleton
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (data.data.length === 0) {
    return <EmptyState title="No new words today" description="You have met every word in the list. Keep reviewing the ones you are learning." />
  }
  return (
    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      {data.data.map((word) => (
        <WordCard key={word.id} word={word} />
      ))}
    </ul>
  )
}

function PracticeTiles() {
  const { data: paths } = usePaths()
  const path = paths?.find((p) => p.is_system && p.title === ENGLISH_PATH_TITLE)
  return (
    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      {PRACTICE_KINDS.map((kind) => (
        <li key={kind.value}>
          <Link to={`/english/practice/${kind.value}`} className={tileClass}>
            <span className="font-semibold">{kind.label}</span>
            <span className="mt-1 block text-sm text-slate-600 dark:text-slate-300">{kind.description}</span>
          </Link>
        </li>
      ))}
      {path && (
        <li>
          <Link to={`/paths/${path.id}`} className={tileClass}>
            <span className="font-semibold">Grammar and reading</span>
            <span className="mt-1 block text-sm text-slate-600 dark:text-slate-300">{path.topics_count} short lessons with questions</span>
          </Link>
        </li>
      )}
    </ul>
  )
}

function History() {
  const [page, setPage] = useState(1)
  const { data, isPending, isError, error, refetch, isPlaceholderData } = useSubmissions(page)

  if (isPending) return skeleton
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  if (data.data.length === 0) return <EmptyState title="No practice yet" description="Pick an exercise above and write or speak your first answer." />
  return (
    <div className={`space-y-3 ${isPlaceholderData ? 'opacity-60' : ''}`}>
      <ul className="divide-y divide-slate-200 dark:divide-slate-800">
        {data.data.map((s) => (
          <li key={s.id} className="flex flex-wrap items-center gap-3 py-3">
            <Link to={`/english/submissions/${s.id}`} className="min-w-0 flex-1 truncate font-semibold hover:underline">
              {s.prompt?.title ?? s.response_text}
            </Link>
            <Badge>{PRACTICE_KINDS.find((k) => k.value === s.kind)?.label}</Badge>
            <span className="text-xs text-slate-500">{dateFormat.format(new Date(s.created_at))}</span>
            <ScoreBadge score={s.score} />
          </li>
        ))}
      </ul>
      <Pager page={page} lastPage={data.meta.last_page} onPage={setPage} />
    </div>
  )
}

/** /english: today's words, practice exercises and past texts. */
export default function EnglishPage() {
  return (
    <div className="space-y-8">
      <header className="space-y-1">
        <h1 className="text-3xl font-extrabold tracking-tight">English</h1>
        <p className="text-sm text-slate-600 dark:text-slate-300">Learn the words you need at work, and practise writing and speaking with feedback.</p>
      </header>
      <section className="space-y-3">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h2 className="text-xl font-bold">Today’s words</h2>
          <Link to="/english/vocabulary" className="text-sm font-semibold hover:underline">
            All words
          </Link>
        </div>
        <DailyWords />
      </section>
      <section className="space-y-3">
        <h2 className="text-xl font-bold">Practise</h2>
        <PracticeTiles />
      </section>
      <Card title="Your practice">
        <History />
      </Card>
    </div>
  )
}
