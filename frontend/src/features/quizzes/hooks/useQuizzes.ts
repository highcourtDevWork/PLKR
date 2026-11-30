import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from '../api/quizzes'
import type { QuizAttemptDetail } from '../types'

export const quizKeys = {
  quizzes: ['quizzes'] as const,
  attempts: ['quiz-attempts'] as const,
  attemptList: (page: number) => [...quizKeys.attempts, 'list', page] as const,
  attempt: (id: number) => [...quizKeys.attempts, 'detail', id] as const,
}

// Saved quizzes
export const useQuizzes = () => useQuery({ queryKey: quizKeys.quizzes, queryFn: api.listQuizzes })

function useQuizMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: quizKeys.quizzes }) })
}

export const useCreateQuiz = () => useQuizMutation(api.createQuiz)
export const useUpdateQuiz = () =>
  useQuizMutation(({ id, input }: { id: number; input: Parameters<typeof api.updateQuiz>[1] }) => api.updateQuiz(id, input))
export const useDeleteQuiz = () => useQuizMutation((id: number) => api.deleteQuiz(id))

// Attempts
export const useAttempts = (page: number) =>
  useQuery({ queryKey: quizKeys.attemptList(page), queryFn: () => api.listAttempts(page), placeholderData: keepPreviousData })

export const useAttempt = (id: number) => useQuery({ queryKey: quizKeys.attempt(id), queryFn: () => api.getAttempt(id) })

/** Responses that return the whole attempt replace the cached one, and the history and quiz counts refresh. */
function useAttemptMutation<TArgs>(mutationFn: (args: TArgs) => Promise<QuizAttemptDetail>) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: (attempt) => {
      queryClient.setQueryData(quizKeys.attempt(attempt.id), attempt)
      return Promise.all([
        queryClient.invalidateQueries({ queryKey: [...quizKeys.attempts, 'list'] }),
        queryClient.invalidateQueries({ queryKey: quizKeys.quizzes }),
      ])
    },
  })
}

export const useStartAttempt = () => useAttemptMutation(api.startAttempt)
export const useSubmitAttempt = () => useAttemptMutation((id: number) => api.submitAttempt(id))
export const useSelfGrade = () =>
  useAttemptMutation(({ attemptId, questionId, score }: { attemptId: number; questionId: number; score: 0 | 0.5 | 1 }) =>
    api.selfGrade(attemptId, questionId, score),
  )

/** Autosave of one answer. The player keeps its own copy of the answers, so the cache isn't touched. */
export const useSaveAnswer = () =>
  useMutation({
    mutationFn: ({ attemptId, questionId, input }: { attemptId: number; questionId: number; input: Parameters<typeof api.saveAnswer>[2] }) =>
      api.saveAnswer(attemptId, questionId, input),
  })

/** Queues AI grading. The caller polls the returned generation (useGeneration), which refetches the attempt when done. */
export const useAiGrade = () => {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (attemptId: number) => api.aiGrade(attemptId),
    // aiKeys.usage, spelled out: ai/hooks imports this module.
    onSettled: () => queryClient.invalidateQueries({ queryKey: ['ai', 'usage'] }),
  })
}
