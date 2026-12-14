import { useState } from 'react'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/Modal'
import { Alert, ErrorState } from '@/components/ui/states'
import { AiButton, AiOffHint } from '@/features/ai/components/AiGate'
import { toApiError } from '@/lib/errors'
import { useCreateDiagram, useDeleteDiagram, useDiagrams, useDraftDiagram, useUpdateDiagram } from '../hooks/useWorkspace'
import { DIAGRAM_STARTER, LIMITS, type Diagram } from '../types'
import { MermaidView } from './MermaidView'

const TEMPLATES = [
  { label: 'Flowchart', source: DIAGRAM_STARTER },
  { label: 'Sequence', source: 'sequenceDiagram\n  participant B as Browser\n  participant S as Server\n  participant D as Database\n  B->>S: GET /users/1\n  S->>D: SELECT * FROM users WHERE id = 1\n  D-->>S: row\n  S-->>B: 200 JSON\n' },
  { label: 'ER diagram', source: 'erDiagram\n  USER ||--o{ ORDER : places\n  ORDER ||--|{ ORDER_ITEM : contains\n  PRODUCT ||--o{ ORDER_ITEM : "is in"\n' },
  { label: 'Class', source: 'classDiagram\n  class Shape {\n    +area() float\n  }\n  Shape <|-- Circle\n  Shape <|-- Square\n' },
]

type Selection = number | 'new'
interface Draft {
  title: string
  source: string
}

const fieldClass =
  'rounded-lg border-[1.5px] border-slate-900 bg-white px-3 py-1.5 text-sm focus:shadow-hard-sm focus:outline-none dark:border-black dark:bg-slate-900'

/** The Diagram tab: the user's Mermaid diagrams on a topic, with a live preview and an AI draft. */
export default function DiagramTab({ topicId, topicTitle }: { topicId: number; topicTitle: string }) {
  const { data: diagrams, isPending, isError, error, refetch } = useDiagrams(topicId)
  if (isPending) return <div className="h-64 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) return <ErrorState message={error.message} onRetry={() => void refetch()} />
  return <DiagramWorkspace topicId={topicId} topicTitle={topicTitle} diagrams={diagrams} />
}

/** Opens the most recent diagram, or a new one when there is none. */
function DiagramWorkspace({ topicId, topicTitle, diagrams }: { topicId: number; topicTitle: string; diagrams: Diagram[] }) {
  const create = useCreateDiagram(topicId)
  const update = useUpdateDiagram(topicId)
  const remove = useDeleteDiagram(topicId)
  const draftAi = useDraftDiagram(topicId)

  const draftOf = (diagram?: Diagram): Draft =>
    diagram ? { title: diagram.title, source: diagram.source } : { title: `${topicTitle} diagram`.slice(0, LIMITS.title), source: DIAGRAM_STARTER }

  const [selected, setSelected] = useState<Selection>(() => diagrams[0]?.id ?? 'new')
  const [draft, setDraft] = useState<Draft>(() => draftOf(diagrams[0]))
  const [dirty, setDirty] = useState(false)
  const [focus, setFocus] = useState('')
  const [pending, setPending] = useState<Selection | null>(null) // a switch waiting for "discard changes?"
  const [deleting, setDeleting] = useState(false)

  const open = (target: Selection, list: Diagram[] = diagrams) => {
    setSelected(target)
    setDraft(draftOf(target === 'new' ? undefined : list.find((d) => d.id === target)))
    setDirty(false)
  }

  const edit = (patch: Partial<Draft>) => {
    setDraft((d) => ({ ...d, ...patch }))
    setDirty(true)
  }
  const switchTo = (target: Selection) => (dirty ? setPending(target) : open(target))

  const save = () => {
    const input = { title: draft.title.trim(), source: draft.source }
    if (selected === 'new') {
      create.mutate(input, { onSuccess: (d) => (setSelected(d.id), setDirty(false)) })
    } else {
      update.mutate({ id: selected, input }, { onSuccess: () => setDirty(false) })
    }
  }

  const generate = () =>
    draftAi.mutate(focus.trim() || null, {
      onSuccess: ({ source }) => edit({ source }),
    })

  const failed = [create, update, remove, draftAi].find((m) => m.isError)
  const failure = failed ? toApiError(failed.error) : null

  const tooLong = draft.source.length > LIMITS.source
  const canSave = draft.title.trim() !== '' && draft.source.trim() !== '' && !tooLong

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <label className="sr-only" htmlFor="diagram-select">
          Diagram
        </label>
        <select id="diagram-select" className={fieldClass} value={selected} onChange={(e) => switchTo(e.target.value === 'new' ? 'new' : Number(e.target.value))}>
          {diagrams.map((d) => (
            <option key={d.id} value={d.id}>
              {d.title}
            </option>
          ))}
          {selected === 'new' && <option value="new">New diagram (unsaved)</option>}
        </select>
        <Button variant="secondary" onClick={() => switchTo('new')}>
          + New
        </Button>
        <label className="sr-only" htmlFor="diagram-title">
          Title
        </label>
        <input id="diagram-title" className={`${fieldClass} min-w-48 flex-1`} value={draft.title} maxLength={LIMITS.title} onChange={(e) => edit({ title: e.target.value })} placeholder="Title" />
        <Button onClick={save} disabled={!canSave || !dirty} loading={create.isPending || update.isPending}>
          Save
        </Button>
        {selected !== 'new' && (
          <Button variant="ghost" onClick={() => setDeleting(true)}>
            Delete
          </Button>
        )}
        {dirty && <span className="text-xs font-semibold text-amber-700 dark:text-amber-400">Unsaved changes</span>}
      </div>

      {failure && <Alert>{Object.values(failure.errors)[0]?.[0] ?? failure.message}</Alert>}

      <div className="grid gap-4 lg:grid-cols-2">
        <div className="space-y-2">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <label htmlFor="diagram-source" className="text-xs font-bold tracking-widest text-slate-500 uppercase">
              Mermaid
            </label>
            <div className="flex flex-wrap gap-1">
              {TEMPLATES.map((t) => (
                <button
                  key={t.label}
                  type="button"
                  onClick={() => edit({ source: t.source })}
                  className="rounded-full border-[1.5px] border-slate-300 px-2 py-0.5 text-xs hover:border-slate-900 dark:border-slate-700"
                >
                  {t.label}
                </button>
              ))}
            </div>
          </div>
          <textarea
            id="diagram-source"
            value={draft.source}
            onChange={(e) => edit({ source: e.target.value })}
            spellCheck={false}
            aria-invalid={tooLong || undefined}
            className="block h-[420px] w-full resize-y rounded-xl border-[1.5px] border-slate-900 bg-white p-3 font-mono text-[13px] leading-relaxed focus:shadow-hard-sm focus:outline-none dark:border-black dark:bg-slate-900"
          />
          <p className={`text-xs ${tooLong ? 'text-red-600' : 'text-slate-500'}`}>
            {draft.source.length.toLocaleString()} / {LIMITS.source.toLocaleString()} characters ·{' '}
            <a href="https://mermaid.js.org/intro/syntax-reference.html" target="_blank" rel="noopener noreferrer" className="underline">
              Mermaid syntax
            </a>
          </p>
        </div>
        <div className="space-y-2">
          <p className="text-xs font-bold tracking-widest text-slate-500 uppercase">Preview</p>
          <div className="min-h-[420px] rounded-xl border-[1.5px] border-slate-300 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <MermaidView source={draft.source} />
          </div>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2 rounded-xl border-[1.5px] border-violet-300 bg-violet-50 p-3 dark:border-violet-800 dark:bg-violet-950/40">
        <label className="sr-only" htmlFor="diagram-focus">
          Focus for the AI draft
        </label>
        <input
          id="diagram-focus"
          className={`${fieldClass} min-w-48 flex-1`}
          value={focus}
          maxLength={300}
          onChange={(e) => setFocus(e.target.value)}
          placeholder="Optional focus, e.g. the request lifecycle"
        />
        <AiButton variant="secondary" onClick={generate} loading={draftAi.isPending}>
          Draft diagram ✦
        </AiButton>
        <span className="text-xs text-slate-500">Replaces the text on the left; nothing is saved until you click Save.</span>
        <AiOffHint className="w-full" />
      </div>

      <ConfirmDialog
        open={pending !== null}
        title="Discard unsaved changes?"
        message="Your changes to this diagram haven't been saved."
        confirmLabel="Discard"
        onClose={() => setPending(null)}
        onConfirm={() => {
          if (pending !== null) open(pending)
          setPending(null)
        }}
      />
      <ConfirmDialog
        open={deleting}
        title="Delete diagram?"
        message={`“${draft.title}” will be deleted.`}
        loading={remove.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() =>
          typeof selected === 'number' &&
          remove.mutate(selected, {
            onSuccess: () => {
              setDeleting(false)
              const next = diagrams.find((d) => d.id !== selected)
              open(next?.id ?? 'new', diagrams.filter((d) => d.id !== selected))
            },
          })
        }
      />
    </div>
  )
}
