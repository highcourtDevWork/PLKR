import { Link } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { plainExcerpt } from '@/features/notes/excerpt'
import type { Question, QuestionStatus } from '../types'
import { CategoryBadge, Difficulty, TypeBadge } from './badges'

const STATUS_LABELS: Record<QuestionStatus, string> = {
  draft: 'Draft',
  pending_review: 'Awaiting review',
  approved: 'Approved',
  rejected: 'Rejected',
  archived: 'Archived',
}

/** Question rows for the bank and the topic Questions tab. */
export function QuestionList({ questions, showTopic = true }: { questions: Question[]; showTopic?: boolean }) {
  return (
    <ul className="divide-y divide-slate-200 rounded-xl bg-white border-[1.5px] border-slate-300 dark:divide-slate-800 dark:bg-slate-900 dark:border-slate-800">
      {questions.map((q) => (
        <li key={q.id}>
          <Link to={`/questions/${q.id}`} className="block p-4 hover:bg-slate-50 dark:hover:bg-slate-800/50">
            <p className="line-clamp-2 text-sm font-medium">{plainExcerpt(q.stem)}</p>
            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
              <TypeBadge type={q.type} />
              <CategoryBadge category={q.category} />
              <Difficulty value={q.difficulty} />
              {q.is_system && <Badge>Built-in</Badge>}
              {q.status !== 'approved' && <Badge tone="amber">{STATUS_LABELS[q.status]}</Badge>}
              {showTopic && q.topic && <span>▤ {q.topic.title}</span>}
              {q.tags.map((t) => (
                <span key={t.id} className="rounded-full bg-slate-100 px-2 py-0.5 dark:bg-slate-800">
                  #{t.name}
                </span>
              ))}
            </div>
          </Link>
        </li>
      ))}
    </ul>
  )
}
