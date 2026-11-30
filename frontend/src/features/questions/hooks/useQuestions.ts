import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { learningKeys } from '@/features/learning-paths/hooks/useLearningPaths'
import * as api from '../api/questions'
import type { QuestionPayload } from '../schemas'
import type { QuestionFilters } from '../types'

export const questionKeys = {
  questions: ['questions'] as const,
  list: (filters: QuestionFilters) => [...questionKeys.questions, 'list', filters] as const,
  question: (id: number) => [...questionKeys.questions, 'detail', id] as const,
}

/** Question writes change lists, tag counts, search results and the topic page's questions_count. */
function useQuestionMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: questionKeys.questions }),
        queryClient.invalidateQueries({ queryKey: learningKeys.topics }),
        queryClient.invalidateQueries({ queryKey: ['tags'] }),
        queryClient.invalidateQueries({ queryKey: ['search'] }),
      ]),
  })
}

export const useQuestions = (filters: QuestionFilters) =>
  useQuery({ queryKey: questionKeys.list(filters), queryFn: () => api.listQuestions(filters), placeholderData: keepPreviousData })

export const useQuestion = (id: number) => useQuery({ queryKey: questionKeys.question(id), queryFn: () => api.getQuestion(id) })

export const useCreateQuestion = () => useQuestionMutation((input: QuestionPayload) => api.createQuestion(input))
export const useUpdateQuestion = () =>
  useQuestionMutation(({ id, input }: { id: number; input: Partial<QuestionPayload> }) => api.updateQuestion(id, input))
export const useDeleteQuestion = () => useQuestionMutation((id: number) => api.deleteQuestion(id))
export const useReviewQuestions = () => useQuestionMutation(api.reviewQuestions)
