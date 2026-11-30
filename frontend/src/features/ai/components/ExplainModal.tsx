import { useState } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/Button'
import { Modal } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { Markdown } from '@/features/notes/components/Markdown'
import { useCreateNote } from '@/features/notes/hooks/useNotes'
import { toApiError } from '@/lib/errors'
import { aiErrorMessage } from '../errors'
import { useExplain } from '../hooks/useAi'
import { EXPLAIN_LEVELS, levelLabel, type ExplainLevel } from '../types'

/**
 * "Explain ✦" on a topic: pick a level, read the Markdown explanation, optionally keep it as a note.
 * Saving creates the note from the text already shown (POST /notes), so it costs no tokens and keeps
 * exactly what the user read, instead of asking the model again with save_as_note.
 */
export function ExplainModal({ topic, onClose }: { topic: { id: number; title: string }; onClose: () => void }) {
  const [level, setLevel] = useState<ExplainLevel>('beginner')
  const explain = useExplain()
  const save = useCreateNote()
  const result = explain.data

  const run = () => {
    save.reset()
    explain.mutate({ topic_id: topic.id, level })
  }

  const saveAsNote = () =>
    result &&
    save.mutate({
      title: `${topic.title}: explained (${explain.variables?.level ?? level})`.slice(0, 200),
      kind: 'explanation',
      body: result.explanation,
      topic_id: topic.id,
      tag_ids: [],
      is_pinned: false,
    })

  return (
    <Modal open title={`Explain “${topic.title}”`} onClose={onClose}>
      <div className="space-y-5">
        <fieldset>
          <legend className="mb-2 text-sm font-medium">Level</legend>
          <div className="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Level">
            {EXPLAIN_LEVELS.map((l) => (
              <button
                key={l.value}
                type="button"
                role="radio"
                aria-checked={level === l.value}
                onClick={() => setLevel(l.value)}
                className={`rounded-md px-3 py-2 text-left text-sm ring-1 ${
                  level === l.value
                    ? 'bg-indigo-50 ring-indigo-500 dark:bg-indigo-950 dark:ring-indigo-500'
                    : 'ring-slate-300 hover:bg-slate-50 dark:ring-slate-700 dark:hover:bg-slate-800'
                }`}
              >
                <span className="block font-medium">{l.label}</span>
                <span className="block text-xs text-slate-500 dark:text-slate-400">{l.hint}</span>
              </button>
            ))}
          </div>
        </fieldset>

        {explain.isError && <Alert>{aiErrorMessage(explain.error)}</Alert>}

        {explain.isPending && (
          <p className="flex items-center gap-2 text-sm text-slate-500" role="status">
            <span className="animate-pulse" aria-hidden="true">
              ✦
            </span>
            Writing the explanation… this can take a little while.
          </p>
        )}

        {result && !explain.isPending && (
          <section aria-label="Explanation" className="max-h-[50vh] overflow-y-auto rounded-md bg-slate-50 p-4 dark:bg-slate-800/50">
            <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              {explain.variables ? levelLabel(explain.variables.level) : ''} · AI-generated, check it against your sources
            </p>
            <Markdown>{result.explanation}</Markdown>
          </section>
        )}

        {save.isError && <Alert>{toApiError(save.error).message}</Alert>}
        {save.data && (
          <Alert tone="success">
            Saved.{' '}
            <Link to={`/notes/${save.data.id}`} className="font-medium underline">
              Open the note
            </Link>
          </Alert>
        )}

        <div className="flex flex-wrap justify-end gap-3">
          <Button variant="secondary" onClick={onClose}>
            Close
          </Button>
          {result && !explain.isPending && !save.data && (
            <Button variant="secondary" loading={save.isPending} onClick={saveAsNote}>
              Save as note
            </Button>
          )}
          <Button onClick={run} loading={explain.isPending}>
            {result ? 'Explain again' : 'Explain'}
          </Button>
        </div>
      </div>
    </Modal>
  )
}
