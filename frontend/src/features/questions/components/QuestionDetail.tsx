import type { ReactNode } from 'react'
import { Markdown } from '@/features/notes/components/Markdown'
import type { Question } from '../types'
import { CategoryBadge, Difficulty, TypeBadge } from './badges'

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="rounded-xl bg-white p-5 border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800">
      <h2 className="mb-3 text-sm font-semibold text-slate-500 dark:text-slate-400">{title}</h2>
      {children}
    </section>
  )
}

/** Read-only view of a question with its answer: the system bank, or any question you can't edit. */
export function QuestionDetail({ question }: { question: Question }) {
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <TypeBadge type={question.type} />
        <CategoryBadge category={question.category} />
        <Difficulty value={question.difficulty} />
      </div>

      <Section title="Question">
        <Markdown>{question.stem}</Markdown>
      </Section>

      {question.options && question.options.length > 0 && (
        <Section title="Options">
          <ul className="space-y-2">
            {question.options.map((o) => (
              <li
                key={o.id}
                className={`rounded-md px-3 py-2 text-sm ring-1 ${
                  o.is_correct ? 'bg-emerald-50 ring-emerald-300 dark:bg-emerald-950/40 dark:ring-emerald-800' : 'ring-slate-200 dark:ring-slate-800'
                }`}
              >
                <div className="flex items-start gap-2">
                  <span aria-hidden="true">{o.is_correct ? '✓' : '·'}</span>
                  <div className="min-w-0 flex-1">
                    <Markdown>{o.body}</Markdown>
                    {o.explanation && <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{o.explanation}</p>}
                  </div>
                  {o.is_correct && <span className="sr-only">(correct)</span>}
                </div>
              </li>
            ))}
          </ul>
        </Section>
      )}

      {question.starter_code && (
        <Section title={`Starter code${question.code_language ? ` (${question.code_language})` : ''}`}>
          <Markdown>{'```' + (question.code_language ?? '') + '\n' + question.starter_code + '\n```'}</Markdown>
        </Section>
      )}

      {question.expected_answer && (
        <Section title="Expected answer">
          <Markdown>{question.type === 'coding' && !question.expected_answer.includes('```') ? '```' + (question.code_language ?? '') + '\n' + question.expected_answer + '\n```' : question.expected_answer}</Markdown>
        </Section>
      )}

      {question.explanation && (
        <Section title="Explanation">
          <Markdown>{question.explanation}</Markdown>
        </Section>
      )}

      {question.references.length > 0 && (
        <Section title="References">
          <ul className="list-disc space-y-1 pl-5 text-sm">
            {question.references.map((r) => (
              <li key={r.url}>
                <a href={r.url} target="_blank" rel="noopener noreferrer" className="text-indigo-600 hover:underline dark:text-indigo-400">
                  {r.title}
                </a>
              </li>
            ))}
          </ul>
        </Section>
      )}
    </div>
  )
}
