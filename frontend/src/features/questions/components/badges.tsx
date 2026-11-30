import { Badge } from '@/components/ui/Badge'
import { categoryLabel, typeLabel, type QuestionCategory, type QuestionType } from '../types'

export function TypeBadge({ type }: { type: QuestionType }) {
  return <Badge tone="indigo">{typeLabel(type)}</Badge>
}

export function CategoryBadge({ category }: { category: QuestionCategory }) {
  return <Badge>{categoryLabel(category)}</Badge>
}

/** Difficulty 1–5 as filled dots, with the number for screen readers. */
export function Difficulty({ value }: { value: number }) {
  return (
    <span className="inline-flex items-center gap-0.5" title={`Difficulty ${value} of 5`} aria-label={`Difficulty ${value} of 5`}>
      {[1, 2, 3, 4, 5].map((i) => (
        <span key={i} aria-hidden="true" className={`size-1.5 rounded-full ${i <= value ? 'bg-amber-500' : 'bg-slate-300 dark:bg-slate-700'}`} />
      ))}
    </span>
  )
}
