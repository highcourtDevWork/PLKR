import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { aiKeys } from '@/features/ai/hooks/useAi'
import { learningKeys } from '@/features/learning-paths/hooks/useLearningPaths'
import * as api from '../api/workspace'

// Under the topic's key, so refreshing a topic also refreshes its tab counts.
export const workspaceKeys = {
  diagrams: (topicId: number) => [...learningKeys.topic(topicId), 'diagrams'] as const,
  solutions: (topicId: number) => [...learningKeys.topic(topicId), 'code-solutions'] as const,
}

export const useDiagrams = (topicId: number) => useQuery({ queryKey: workspaceKeys.diagrams(topicId), queryFn: () => api.listDiagrams(topicId) })
export const useSolutions = (topicId: number) => useQuery({ queryKey: workspaceKeys.solutions(topicId), queryFn: () => api.listSolutions(topicId) })

/** Writes refresh the topic (tab counts) and its lists. */
function useTopicMutation<TArgs, TResult>(topicId: number, mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: learningKeys.topic(topicId) }) })
}

export const useCreateDiagram = (topicId: number) =>
  useTopicMutation(topicId, (input: { title: string; source: string }) => api.createDiagram(topicId, input))
export const useUpdateDiagram = (topicId: number) =>
  useTopicMutation(topicId, ({ id, input }: { id: number; input: { title?: string; source?: string } }) => api.updateDiagram(id, input))
export const useDeleteDiagram = (topicId: number) => useTopicMutation(topicId, (id: number) => api.deleteDiagram(id))

export const useCreateSolution = (topicId: number) =>
  useTopicMutation(topicId, (input: Parameters<typeof api.createSolution>[1]) => api.createSolution(topicId, input))
export const useUpdateSolution = (topicId: number) =>
  useTopicMutation(topicId, ({ id, input }: { id: number; input: Parameters<typeof api.updateSolution>[1] }) => api.updateSolution(id, input))
export const useDeleteSolution = (topicId: number) => useTopicMutation(topicId, (id: number) => api.deleteSolution(id))

/** AI calls also refresh today's token usage. */
function useAiTopicMutation<TArgs, TResult>(topicId: number, mutationFn: (args: TArgs) => Promise<TResult>, refreshTopic: boolean) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSettled: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: aiKeys.usage }),
        refreshTopic ? queryClient.invalidateQueries({ queryKey: learningKeys.topic(topicId) }) : undefined,
      ]),
  })
}

export const useDraftDiagram = (topicId: number) => useAiTopicMutation(topicId, (focus: string | null) => api.draftDiagram(topicId, focus), false)
export const useReviewSolution = (topicId: number) => useAiTopicMutation(topicId, (id: number) => api.reviewSolution(id), true)
