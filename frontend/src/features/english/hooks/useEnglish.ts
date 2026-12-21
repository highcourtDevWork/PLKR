import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { aiKeys } from '@/features/ai/hooks/useAi'
import { flashcardKeys, revisionKeys } from '@/features/revision/hooks/useRevision'
import * as api from '../api/english'
import type { PracticeKind, PracticeSubmission } from '../types'

export const englishKeys = {
  words: ['english', 'words'] as const,
  daily: ['english', 'words', 'daily'] as const,
  vocabulary: (filters: api.VocabularyFilters) => ['english', 'words', 'list', filters] as const,
  prompts: (kind: PracticeKind) => ['english', 'prompts', kind] as const,
  submissionList: ['english', 'submissions', 'list'] as const,
  submission: (id: number) => ['english', 'submissions', 'detail', id] as const,
}

export const useDailyWords = () => useQuery({ queryKey: englishKeys.daily, queryFn: api.getDailyWords })
export const useVocabulary = (filters: api.VocabularyFilters) =>
  useQuery({ queryKey: englishKeys.vocabulary(filters), queryFn: () => api.listVocabulary(filters), placeholderData: keepPreviousData })
export const usePrompts = (kind: PracticeKind, enabled = true) =>
  useQuery({ queryKey: englishKeys.prompts(kind), queryFn: () => api.listPrompts(kind), enabled })
export const useSubmissions = (page: number) =>
  useQuery({ queryKey: [...englishKeys.submissionList, page], queryFn: () => api.listSubmissions(page), placeholderData: keepPreviousData })
export const useSubmission = (id: number) => useQuery({ queryKey: englishKeys.submission(id), queryFn: () => api.getSubmission(id) })

/** Learning a word adds a flashcard, so the revision counts change too. */
export function useSetWordStatus() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'learning' | 'known' }) => api.setWordStatus(id, status),
    onSuccess: () =>
      Promise.all([englishKeys.words, revisionKeys.all, flashcardKeys.flashcards].map((queryKey) => queryClient.invalidateQueries({ queryKey }))),
  })
}

export function useCreateSubmission() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.createSubmission,
    onSuccess: (submission: PracticeSubmission) => {
      queryClient.setQueryData(englishKeys.submission(submission.id), submission)
      return Promise.all([
        queryClient.invalidateQueries({ queryKey: englishKeys.submissionList }),
        queryClient.invalidateQueries({ queryKey: englishKeys.prompts(submission.kind) }),
      ])
    },
  })
}

export function useRequestFeedback() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.requestFeedback,
    onSuccess: (submission: PracticeSubmission) => {
      queryClient.setQueryData(englishKeys.submission(submission.id), submission)
      return queryClient.invalidateQueries({ queryKey: englishKeys.submissionList })
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: aiKeys.usage }),
  })
}
