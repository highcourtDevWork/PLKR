import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '@/components/ui/Button'
import { EmptyState, ErrorState } from '@/components/ui/states'
import { TopicPicker, type PickedTopic } from '@/features/notes/components/TopicPicker'
import { useDebouncedValue } from '@/hooks/useDebouncedValue'
import { FlashcardList } from '../components/FlashcardList'
import { RevisionNav } from '../components/RevisionNav'
import { useFlashcards } from '../hooks/useRevision'

/** /flashcards: own and built-in cards, filtered by topic and text. */
export default function FlashcardsPage() {
  const navigate = useNavigate()
  const [search, setSearch] = useState('')
  const q = useDebouncedValue(search.trim())
  const [topic, setTopic] = useState<PickedTopic | null>(null)
  const [page, setPage] = useState({ key: '', value: 1 })
  // A filter change goes back to page 1.
  const filterKey = `${q}|${topic?.id ?? ''}`
  const current = page.key === filterKey ? page.value : 1

  const { data, isPending, isError, error, refetch, isPlaceholderData } = useFlashcards({ q: q || undefined, topic_id: topic?.id, page: current })
  const filtered = !!q || !!topic
  const newCard = () => navigate(topic ? `/flashcards/new?topic_id=${topic.id}` : '/flashcards/new')
  const meta = data?.meta

  return (
    <div className="space-y-6">
      <RevisionNav description="Cards you write yourself and the built-in ones. New cards are added to your revision." />

      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-1 flex-wrap items-end gap-4">
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search front and back…"
            aria-label="Search flashcards"
            className="min-w-56 flex-1 rounded-md border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 ring-inset dark:bg-slate-900 dark:ring-slate-700"
          />
          <TopicPicker value={topic} onChange={setTopic} emptyLabel="All topics" />
        </div>
        <Button onClick={newCard}>+ New flashcard</Button>
      </div>

      {isPending ? (
        <div className="space-y-2" aria-busy="true">
          {[0, 1, 2].map((i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : data.data.length === 0 ? (
        filtered ? (
          <EmptyState title="No matching flashcards" description="Try other words or another topic." />
        ) : (
          <EmptyState
            title="No flashcards yet"
            description="Write a question on the front and the answer on the back. Each card is scheduled for spaced repetition."
            action={<Button onClick={newCard}>Write your first card</Button>}
          />
        )
      ) : (
        <div className={`space-y-4 ${isPlaceholderData ? 'opacity-60' : ''}`}>
          <FlashcardList cards={data.data} />
          {meta && meta.last_page > 1 && (
            <nav className="flex items-center justify-between text-sm" aria-label="Pagination">
              <Button variant="secondary" disabled={meta.current_page <= 1} onClick={() => setPage({ key: filterKey, value: meta.current_page - 1 })}>
                ← Previous
              </Button>
              <span className="text-slate-500">
                Page {meta.current_page} of {meta.last_page} · {meta.total} cards
              </span>
              <Button
                variant="secondary"
                disabled={meta.current_page >= meta.last_page}
                onClick={() => setPage({ key: filterKey, value: meta.current_page + 1 })}
              >
                Next →
              </Button>
            </nav>
          )}
        </div>
      )}
    </div>
  )
}
