import { ProgressBar } from '@/components/ui/Badge'
import { Card } from '@/components/ui/states'
import type { EnglishFeedback } from '../types'
import { ScoreBadge } from './ScoreBadge'

const RATINGS = [
  ['grammar', 'Grammar'],
  ['vocabulary', 'Vocabulary'],
  ['clarity', 'Clarity'],
  ['tone', 'Tone'],
] as const

function Points({ title, items }: { title: string; items: string[] }) {
  if (items.length === 0) return null
  return (
    <div>
      <h3 className="text-sm font-semibold">{title}</h3>
      <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">
        {items.map((item) => (
          <li key={item}>{item}</li>
        ))}
      </ul>
    </div>
  )
}

export function FeedbackView({ feedback, score }: { feedback: EnglishFeedback; score: number | null }) {
  return (
    <div className="space-y-5">
      <Card title="Feedback">
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <ScoreBadge score={score} />
            <p className="min-w-0 flex-1 text-sm">{feedback.summary}</p>
          </div>
          <dl className="grid gap-3 sm:grid-cols-2">
            {RATINGS.map(([key, label]) => (
              <div key={key} className="space-y-1">
                <div className="flex justify-between text-sm">
                  <dt>{label}</dt>
                  <dd>{feedback.ratings[key]}/5</dd>
                </div>
                <ProgressBar value={feedback.ratings[key] * 20} label={label} />
              </div>
            ))}
          </dl>
          <Points title="What you did well" items={feedback.strengths} />
          <Points title="Practise next" items={feedback.improvements} />
        </div>
      </Card>

      <Card title="Corrected version">
        <p className="text-sm leading-relaxed whitespace-pre-wrap">{feedback.corrected_text}</p>
      </Card>

      {feedback.corrections.length > 0 && (
        <Card title="Corrections">
          <ul className="space-y-4">
            {feedback.corrections.map((c, index) => (
              <li key={index} className="space-y-1 text-sm">
                <p>
                  <del className="text-rose-700 dark:text-rose-300">{c.original}</del> <span aria-hidden="true">→</span>{' '}
                  <ins className="font-semibold text-emerald-700 no-underline dark:text-emerald-300">{c.corrected}</ins>
                </p>
                <p className="text-slate-600 dark:text-slate-300">{c.reason}</p>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  )
}
