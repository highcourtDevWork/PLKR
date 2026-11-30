import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { learningKeys } from '@/features/learning-paths/hooks/useLearningPaths'
import * as api from '../api/revision'
import type { FlashcardPayload, NoteFlashcardsPayload } from '../schemas'
import type { FlashcardFilters, QueueScope, ScheduleFilters } from '../types'

export const revisionKeys = {
  all: ['revision'] as const,
  queue: (scope: QueueScope) => [...revisionKeys.all, 'queue', scope] as const,
  summary: ['revision', 'summary'] as const,
  forecast: ['revision', 'forecast'] as const,
  schedules: ['revision', 'schedules'] as const,
  scheduleList: (filters: ScheduleFilters) => [...revisionKeys.schedules, filters] as const,
}

export const flashcardKeys = {
  flashcards: ['flashcards'] as const,
  list: (filters: FlashcardFilters) => [...flashcardKeys.flashcards, 'list', filters] as const,
  flashcard: (id: number) => [...flashcardKeys.flashcards, 'detail', id] as const,
}

/** Anything that adds, removes or changes schedules: counts, lists, the forecast and the cards' schedule badges. */
function useRevisionMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>, alsoTopics = false) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: revisionKeys.all }),
        queryClient.invalidateQueries({ queryKey: flashcardKeys.flashcards }),
        // Topic pages show flashcards_count.
        alsoTopics && queryClient.invalidateQueries({ queryKey: learningKeys.topics }),
      ]),
  })
}

// Flashcards
export const useFlashcards = (filters: FlashcardFilters) =>
  useQuery({ queryKey: flashcardKeys.list(filters), queryFn: () => api.listFlashcards(filters), placeholderData: keepPreviousData })

export const useFlashcard = (id: number) => useQuery({ queryKey: flashcardKeys.flashcard(id), queryFn: () => api.getFlashcard(id) })

export const useCreateFlashcard = () => useRevisionMutation((input: FlashcardPayload) => api.createFlashcard(input), true)
export const useUpdateFlashcard = () =>
  useRevisionMutation(({ id, input }: { id: number; input: Partial<FlashcardPayload> }) => api.updateFlashcard(id, input), true)
export const useDeleteFlashcard = () => useRevisionMutation((id: number) => api.deleteFlashcard(id), true)
export const useCreateNoteFlashcards = () =>
  useRevisionMutation(({ noteId, input }: { noteId: number; input: NoteFlashcardsPayload }) => api.createNoteFlashcards(noteId, input), true)

// Enrolling
export const useEnrollQuestion = () => useRevisionMutation((questionId: number) => api.enrollQuestion(questionId))
export const useEnroll = () => useRevisionMutation(api.enroll)

// Review session
/**
 * The session works through one fetched batch and refetches when it is done, so the queue is never
 * refetched behind its back (no staleness refetches, no invalidation by reviews). Always fresh on mount.
 */
export const useReviewQueue = (scope: QueueScope) =>
  useQuery({
    queryKey: revisionKeys.queue(scope),
    queryFn: () => api.getQueue(scope),
    staleTime: Infinity,
    gcTime: 0,
    refetchOnMount: 'always',
    refetchOnReconnect: false,
  })

/** Recording a review changes the counts, schedules and forecast, but not the session's current batch. */
export function useReview() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: api.review,
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: revisionKeys.summary }),
        queryClient.invalidateQueries({ queryKey: revisionKeys.forecast }),
        queryClient.invalidateQueries({ queryKey: revisionKeys.schedules }),
        queryClient.invalidateQueries({ queryKey: flashcardKeys.flashcards }),
      ]),
  })
}

export const useRevisionSummary = () => useQuery({ queryKey: revisionKeys.summary, queryFn: api.getSummary })

export const useForecast = () => useQuery({ queryKey: revisionKeys.forecast, queryFn: api.getForecast })

// Schedules
export const useSchedules = (filters: ScheduleFilters) =>
  useQuery({ queryKey: revisionKeys.scheduleList(filters), queryFn: () => api.listSchedules(filters), placeholderData: keepPreviousData })

export const useUpdateSchedule = () =>
  useRevisionMutation(({ id, input }: { id: number; input: { is_suspended?: boolean; reset?: boolean } }) => api.updateSchedule(id, input))
export const useDeleteSchedule = () => useRevisionMutation((id: number) => api.deleteSchedule(id))
