import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { learningKeys } from '@/features/learning-paths/hooks/useLearningPaths'
import { noteKeys } from '@/features/notes/hooks/useNotes'
import { questionKeys } from '@/features/questions/hooks/useQuestions'
import { quizKeys } from '@/features/quizzes/hooks/useQuizzes'
import { flashcardKeys, revisionKeys } from '@/features/revision/hooks/useRevision'
import * as api from '../api/ai'
import { isActive, type AiConversation, type AiGenerationKind } from '../types'

export const aiKeys = {
  all: ['ai'] as const,
  usage: ['ai', 'usage'] as const,
  conversations: ['ai', 'conversations'] as const,
  conversationList: () => [...aiKeys.conversations, 'list'] as const,
  conversation: (id: number) => [...aiKeys.conversations, 'detail', id] as const,
  generation: (id: number) => ['ai', 'generations', id] as const,
}

/** How often a queued or running generation is polled. */
export const GENERATION_POLL_MS = 2000

export const useAiUsage = () => useQuery({ queryKey: aiKeys.usage, queryFn: api.getUsage, staleTime: 60_000 })

/**
 * Whether AI is available (a provider key is set on the server). Every AI entry point checks this so
 * buttons are disabled up front instead of failing with 503. Shares the cached usage query.
 */
export function useAiStatus() {
  const { data, isPending } = useAiUsage()
  return { configured: data?.configured === true, checking: isPending }
}

/** Every call that may spend tokens refreshes today's usage. */
const refreshUsage = (queryClient: QueryClient) => queryClient.invalidateQueries({ queryKey: aiKeys.usage })

export function useExplain() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.explain,
    onSettled: () => refreshUsage(queryClient),
  })
}

// Conversations
export const useConversations = () => useQuery({ queryKey: aiKeys.conversationList(), queryFn: api.listConversations })

export const useConversation = (id: number) =>
  useQuery({ queryKey: aiKeys.conversation(id), queryFn: () => api.getConversation(id), enabled: id > 0 })

export function useCreateConversation() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.createConversation,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: aiKeys.conversationList() }),
  })
}

export function useRenameConversation() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, title }: { id: number; title: string }) => api.renameConversation(id, title),
    onSuccess: (conversation) => {
      queryClient.setQueryData<AiConversation>(aiKeys.conversation(conversation.id), (old) => old && { ...old, ...conversation, messages: old.messages })
      return queryClient.invalidateQueries({ queryKey: aiKeys.conversationList() })
    },
  })
}

export function useDeleteConversation() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => api.deleteConversation(id),
    onSuccess: (_, id) => {
      queryClient.removeQueries({ queryKey: aiKeys.conversation(id) })
      return queryClient.invalidateQueries({ queryKey: aiKeys.conversationList() })
    },
  })
}

/**
 * One chat turn. The reply is not streamed and can take many seconds: the page shows the pending user
 * text from `variables` meanwhile. Both returned messages are appended to the cached thread; nothing is
 * stored on the server when the call fails, so the cache is left alone then.
 */
export function useSendMessage(conversationId: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (content: string) => api.sendMessage(conversationId, content),
    onSuccess: ({ user_message, assistant_message }) => {
      queryClient.setQueryData<AiConversation>(
        aiKeys.conversation(conversationId),
        (old) => old && { ...old, messages: [...(old.messages ?? []), user_message, assistant_message].slice(-100) },
      )
      // The first message sets the title, and every message moves the conversation to the top of the list.
      return queryClient.invalidateQueries({ queryKey: aiKeys.conversations })
    },
    onSettled: () => refreshUsage(queryClient),
  })
}

// Generations
export function useStartGeneration() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.createGeneration,
    onSuccess: (generation) => queryClient.setQueryData(aiKeys.generation(generation.id), generation),
    onSettled: () => refreshUsage(queryClient),
  })
}

/** What a finished generation may have changed, by kind. */
function refreshAfter(queryClient: QueryClient, kind: AiGenerationKind) {
  const keys: (readonly unknown[])[] = [aiKeys.usage]
  if (kind === 'questions') keys.push(questionKeys.questions, learningKeys.topics)
  if (kind === 'flashcards') keys.push(flashcardKeys.flashcards, revisionKeys.all, learningKeys.topics)
  if (kind === 'notes' || kind === 'examples' || kind === 'explain') keys.push(noteKeys.notes, learningKeys.topics, ['search'])
  if (kind === 'evaluation') keys.push(quizKeys.attempts)
  return Promise.all(keys.map((queryKey) => queryClient.invalidateQueries({ queryKey })))
}

/** A generation, polled while it is queued or running. When it finishes, the data it touched is refetched. */
export function useGeneration(id: number | null) {
  const queryClient = useQueryClient()
  const query = useQuery({
    queryKey: aiKeys.generation(id ?? 0),
    queryFn: () => api.getGeneration(id ?? 0),
    enabled: id !== null,
    refetchInterval: (q) => (q.state.data && !isActive(q.state.data) ? false : GENERATION_POLL_MS),
  })

  const status = query.data?.status
  const kind = query.data?.kind
  const finished = status === 'succeeded' || status === 'failed'
  useEffect(() => {
    if (finished && kind) void refreshAfter(queryClient, kind)
  }, [finished, kind, queryClient])

  return query
}
