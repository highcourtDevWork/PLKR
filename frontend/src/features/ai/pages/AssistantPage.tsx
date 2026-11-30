import { useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { useTopic } from '@/features/learning-paths/hooks/useLearningPaths'
import { AiButton, AiOffHint } from '../components/AiGate'
import { ChatView } from '../components/ChatView'
import { ConversationList } from '../components/ConversationList'
import { NewConversationModal } from '../components/NewConversationModal'
import { PURPOSES } from '../types'

/**
 * /assistant and /assistant/:conversationId. `?topic_id=` (from a topic page's "Ask the assistant")
 * opens the new-conversation dialog with that topic as context.
 */
export default function AssistantPage() {
  const id = Number(useParams().conversationId) || 0
  const [params, setParams] = useSearchParams()
  const topicId = Number(params.get('topic_id')) || 0
  const { data: topic, isPending: topicPending } = useTopic(topicId, topicId > 0)
  const [creating, setCreating] = useState(false)
  const showNew = creating || (topicId > 0 && !topicPending)

  const closeNew = () => {
    setCreating(false)
    if (topicId) setParams({}, { replace: true })
  }

  return (
    <div className="grid h-[calc(100dvh-7.5rem)] min-h-[28rem] gap-6 lg:grid-cols-[16rem_1fr]">
      <aside className={`min-h-0 flex-col gap-3 overflow-y-auto ${id ? 'hidden lg:flex' : 'flex'}`}>
        <div className="flex items-center justify-between gap-2">
          <h1 className="text-xl font-semibold tracking-tight">Assistant</h1>
          <AiButton onClick={() => setCreating(true)}>+ New</AiButton>
        </div>
        <AiOffHint />
        <ConversationList activeId={id} />
      </aside>

      <section className={`min-h-0 ${id ? 'block' : 'hidden lg:block'}`} aria-label="Conversation">
        {id ? (
          <ChatView key={id} id={id} />
        ) : (
          <div className="flex h-full flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 p-8 text-center dark:border-slate-700">
            <p className="text-3xl text-indigo-600" aria-hidden="true">
              ✦
            </p>
            <h2 className="mt-2 text-sm font-semibold">Pick a conversation or start a new one</h2>
            <ul className="mt-3 space-y-1 text-sm text-slate-500 dark:text-slate-400">
              {PURPOSES.map((p) => (
                <li key={p.value}>
                  <span className="font-medium text-slate-700 dark:text-slate-300">{p.label}</span>: {p.hint}
                </li>
              ))}
            </ul>
          </div>
        )}
      </section>

      {showNew && <NewConversationModal initialTopic={topic ? { id: topic.id, title: topic.title } : null} onClose={closeNew} />}
    </div>
  )
}
