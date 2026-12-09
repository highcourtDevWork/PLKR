import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { plainExcerpt } from '@/features/notes/excerpt'
import type { Flashcard } from '../types'
import { StateBadge } from './badges'

/** Flashcard rows for the flashcards page and the topic Flashcards tab. */
export function FlashcardList({ cards, showTopic = true }: { cards: Flashcard[]; showTopic?: boolean }) {
  return (
    <ul className="divide-y divide-slate-200 rounded-xl bg-white border-[1.5px] border-slate-300 dark:divide-slate-800 dark:bg-slate-900 dark:border-slate-800">
      {cards.map((c) => (
        <li key={c.id}>
          <Link to={`/flashcards/${c.id}`} className="block p-4 hover:bg-slate-50 dark:hover:bg-slate-800/50">
            <p className="line-clamp-2 text-sm font-medium">{plainExcerpt(c.front)}</p>
            <p className="mt-1 line-clamp-1 text-sm text-slate-500 dark:text-slate-400">{plainExcerpt(c.back)}</p>
            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
              {c.schedule ? <StateBadge state={c.schedule.state} /> : <Badge>Not in revision</Badge>}
              {c.schedule?.is_suspended && <Badge tone="amber">Suspended</Badge>}
              {c.is_system && <Badge>Built-in</Badge>}
              {showTopic && c.topic && <span>▤ {c.topic.title}</span>}
            </div>
          </Link>
        </li>
      ))}
    </ul>
  )
}
