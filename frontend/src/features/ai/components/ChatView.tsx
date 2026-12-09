import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useNavigate } from 'react-router'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/fields'
import { ConfirmDialog, Modal } from '@/components/ui/Modal'
import { Alert, ErrorState } from '@/components/ui/states'
import { Markdown } from '@/features/notes/components/Markdown'
import { applyServerErrors, toApiError } from '@/lib/errors'
import { aiErrorMessage } from '../errors'
import { useAiStatus, useConversation, useDeleteConversation, useRenameConversation, useSendMessage } from '../hooks/useAi'
import { MESSAGE_MAX, renameSchema, type RenameInput } from '../schemas'
import { purposeLabel, type AiConversation, type AiMessage } from '../types'
import { AI_SETUP_HINT } from './AiGate'

const FINISH_NOTES: Partial<Record<NonNullable<AiMessage['finish_reason']>, string>> = {
  length: 'The reply was cut off at the length limit. Ask it to continue.',
  content_filter: 'The reply was stopped by the provider’s content filter.',
  error: 'The reply ended with an error.',
}

function Bubble({ role, children, note }: { role: AiMessage['role']; children: ReactNode; note?: string }) {
  const mine = role === 'user'
  return (
    <li className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
      <div
        className={`max-w-[85%] rounded-lg px-4 py-3 text-sm ${
          mine ? 'bg-indigo-600 text-white' : 'bg-white border-[1.5px] border-slate-300 dark:bg-slate-900 dark:border-slate-800'
        }`}
      >
        <span className="sr-only">{mine ? 'You:' : 'Assistant:'}</span>
        {children}
        {note && <p className="mt-2 text-xs text-amber-700 dark:text-amber-300">{note}</p>}
      </div>
    </li>
  )
}

function UserText({ children }: { children: string }) {
  return <p className="whitespace-pre-wrap">{children}</p>
}

function RenameModal({ conversation, onClose }: { conversation: AiConversation; onClose: () => void }) {
  const rename = useRenameConversation()
  const [formError, setFormError] = useState<string | null>(null)
  const form = useForm<RenameInput>({ resolver: zodResolver(renameSchema), defaultValues: { title: conversation.title ?? '' } })
  const onSubmit = form.handleSubmit((values) =>
    rename.mutate({ id: conversation.id, ...values }, { onSuccess: onClose, onError: (e) => setFormError(applyServerErrors(e, form.setError)) }),
  )
  return (
    <Modal open title="Rename conversation" onClose={onClose}>
      <form noValidate onSubmit={onSubmit} className="space-y-5">
        {formError && <Alert>{formError}</Alert>}
        <TextField label="Title" maxLength={200} error={form.formState.errors.title?.message} {...form.register('title')} />
        <div className="flex justify-end gap-3">
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" loading={rename.isPending}>
            Save
          </Button>
        </div>
      </form>
    </Modal>
  )
}

function ContextLine({ conversation }: { conversation: AiConversation }) {
  const { context, context_type } = conversation
  if (context) {
    return (
      <Link to={context.type === 'topic' ? `/topics/${context.id}` : `/notes/${context.id}`} className="hover:text-indigo-600 dark:hover:text-indigo-400">
        {context.type === 'topic' ? '▤' : '✎'} {context.title}
      </Link>
    )
  }
  if (context_type) return <span>The {context_type} this conversation was about was deleted.</span>
  return null
}

/** One conversation: header with rename/delete, the thread, and the composer. */
export function ChatView({ id }: { id: number }) {
  const navigate = useNavigate()
  const { data: conversation, isPending, isError, error, refetch } = useConversation(id)
  const send = useSendMessage(id)
  const remove = useDeleteConversation()
  const { configured, checking } = useAiStatus()
  const [draft, setDraft] = useState('')
  const [renaming, setRenaming] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const scroller = useRef<HTMLDivElement>(null)

  const messageCount = conversation?.messages?.length ?? 0
  useEffect(() => {
    const el = scroller.current
    if (el) el.scrollTop = el.scrollHeight
  }, [messageCount, send.isPending])

  if (isPending) return <div className="h-full animate-pulse rounded-lg bg-slate-200 dark:bg-slate-800" aria-busy="true" />
  if (isError) {
    const status = toApiError(error).status
    return <ErrorState message={status === 404 ? 'This conversation doesn’t exist or was deleted.' : error.message} onRetry={status === 404 ? undefined : () => void refetch()} />
  }

  const submit = () => {
    const content = draft.trim()
    if (!content || send.isPending || !configured) return
    setDraft('')
    // Nothing is stored when the call fails (502, 429, 503): put the text back so it can be resent.
    send.mutate(content, { onError: () => setDraft((current) => current || content) })
  }

  const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault()
      submit()
    }
  }

  const messages = conversation.messages ?? []

  return (
    <div className="flex h-full min-h-0 flex-col gap-3">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 className="truncate text-lg font-semibold">{conversation.title ?? 'New conversation'}</h2>
          <p className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
            <Badge tone="indigo">{purposeLabel(conversation.purpose)}</Badge>
            <ContextLine conversation={conversation} />
          </p>
        </div>
        <div className="flex gap-1">
          <Button variant="ghost" onClick={() => setRenaming(true)}>
            Rename
          </Button>
          <Button variant="ghost" onClick={() => setDeleting(true)}>
            Delete
          </Button>
        </div>
      </header>

      <div ref={scroller} className="min-h-0 flex-1 overflow-y-auto rounded-lg bg-slate-50 p-4 dark:bg-slate-950/40">
        {messages.length === 0 && !send.isPending ? (
          <p className="py-12 text-center text-sm text-slate-500 dark:text-slate-400">
            {conversation.purpose === 'tutor'
              ? 'Tell the tutor what you want to learn. It will ask you questions and give hints.'
              : 'Ask anything. Replies are written in full before they appear, so they can take a few seconds.'}
          </p>
        ) : (
          <ol className="space-y-4" aria-label="Messages">
            {messages.length === 100 && <li className="text-center text-xs text-slate-500">Only the latest 100 messages are shown.</li>}
            {messages.map((m) => (
              <Bubble key={m.id} role={m.role} note={m.finish_reason ? FINISH_NOTES[m.finish_reason] : undefined}>
                {m.role === 'user' ? <UserText>{m.content}</UserText> : <Markdown>{m.content}</Markdown>}
              </Bubble>
            ))}
            {send.isPending && (
              <>
                <Bubble role="user">
                  <UserText>{send.variables}</UserText>
                </Bubble>
                <li className="flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400" role="status">
                  <span className="flex gap-1" aria-hidden="true">
                    <span className="size-1.5 animate-bounce rounded-full bg-current" />
                    <span className="size-1.5 animate-bounce rounded-full bg-current [animation-delay:150ms]" />
                    <span className="size-1.5 animate-bounce rounded-full bg-current [animation-delay:300ms]" />
                  </span>
                  The assistant is writing…
                </li>
              </>
            )}
          </ol>
        )}
      </div>

      {send.isError && <Alert>{aiErrorMessage(send.error, 'This conversation doesn’t exist or was deleted.')}</Alert>}

      <form
        className="flex items-end gap-2"
        onSubmit={(e) => {
          e.preventDefault()
          submit()
        }}
      >
        <label htmlFor="chat-composer" className="sr-only">
          Message
        </label>
        <textarea
          id="chat-composer"
          rows={2}
          value={draft}
          maxLength={MESSAGE_MAX}
          onChange={(e) => setDraft(e.target.value)}
          onKeyDown={onKeyDown}
          disabled={!configured}
          placeholder={configured ? 'Message the assistant (Enter to send, Shift+Enter for a new line)' : checking ? '' : `AI is off. ${AI_SETUP_HINT}`}
          className="block max-h-48 min-h-11 flex-1 resize-y rounded-md border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-slate-300 ring-inset placeholder:text-slate-400 focus:ring-2 focus:ring-indigo-600 disabled:opacity-60 dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700"
        />
        <Button type="submit" disabled={!configured || !draft.trim() || send.isPending} loading={send.isPending}>
          Send
        </Button>
      </form>

      {renaming && <RenameModal conversation={conversation} onClose={() => setRenaming(false)} />}
      <ConfirmDialog
        open={deleting}
        title="Delete conversation?"
        message={`“${conversation.title ?? 'New conversation'}” and its messages will be deleted.`}
        loading={remove.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() => remove.mutate(conversation.id, { onSuccess: () => navigate('/assistant', { replace: true }) })}
      />
    </div>
  )
}
