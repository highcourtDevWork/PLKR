import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '@/components/ui/Button'
import { Modal } from '@/components/ui/Modal'
import { Alert } from '@/components/ui/states'
import { TopicPicker, type PickedTopic } from '@/features/notes/components/TopicPicker'
import { toApiError } from '@/lib/errors'
import { useCreateConversation } from '../hooks/useAi'
import { PURPOSES, type AiPurpose } from '../types'

/** Starts a conversation: a purpose, and optionally a topic as context. Doesn't call the model. */
export function NewConversationModal({ initialTopic = null, onClose }: { initialTopic?: PickedTopic | null; onClose: () => void }) {
  const navigate = useNavigate()
  const create = useCreateConversation()
  const [purpose, setPurpose] = useState<AiPurpose>('assistant')
  const [topic, setTopic] = useState<PickedTopic | null>(initialTopic)
  const error = create.isError ? toApiError(create.error) : null
  const contextError = error?.errors.context_id?.[0] ?? error?.errors.context_type?.[0]

  const submit = () =>
    create.mutate(topic ? { purpose, context_type: 'topic', context_id: topic.id } : { purpose }, {
      onSuccess: (conversation) => {
        onClose()
        navigate(`/assistant/${conversation.id}`)
      },
    })

  return (
    <Modal open title="New conversation" onClose={onClose}>
      <div className="space-y-5">
        {error && !contextError && <Alert>{error.message}</Alert>}
        <fieldset>
          <legend className="mb-2 text-sm font-medium">Mode</legend>
          <div className="space-y-2" role="radiogroup" aria-label="Mode">
            {PURPOSES.map((p) => (
              <button
                key={p.value}
                type="button"
                role="radio"
                aria-checked={purpose === p.value}
                onClick={() => setPurpose(p.value)}
                className={`block w-full rounded-md px-3 py-2 text-left text-sm ring-1 ${
                  purpose === p.value
                    ? 'bg-indigo-50 ring-indigo-500 dark:bg-indigo-950 dark:ring-indigo-500'
                    : 'ring-slate-300 hover:bg-slate-50 dark:ring-slate-700 dark:hover:bg-slate-800'
                }`}
              >
                <span className="font-medium">{p.label}</span>
                <span className="ml-2 text-xs text-slate-500 dark:text-slate-400">{p.hint}</span>
              </button>
            ))}
          </div>
        </fieldset>
        <TopicPicker value={topic} onChange={setTopic} error={contextError} emptyLabel="No topic (general)" />
        <p className="text-xs text-slate-500 dark:text-slate-400">
          With a topic, the assistant also sees your most recent notes on it, unless you turned that off in Settings.
        </p>
        <div className="flex justify-end gap-3">
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button onClick={submit} loading={create.isPending}>
            Start
          </Button>
        </div>
      </div>
    </Modal>
  )
}
