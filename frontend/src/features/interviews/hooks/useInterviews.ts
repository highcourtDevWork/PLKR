import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { aiKeys } from '@/features/ai/hooks/useAi'
import * as api from '../api/interviews'
import type { InterviewSession } from '../types'

export const interviewKeys = {
  profiles: ['interview-profiles'] as const,
  sessions: ['interview-sessions'] as const,
  sessionList: (page: number) => ['interview-sessions', 'list', page] as const,
  session: (id: number) => ['interview-sessions', 'detail', id] as const,
}

export const useProfiles = () => useQuery({ queryKey: interviewKeys.profiles, queryFn: api.listProfiles })
export const useSessions = (page: number) =>
  useQuery({ queryKey: interviewKeys.sessionList(page), queryFn: () => api.listSessions(page), placeholderData: keepPreviousData })
export const useSession = (id: number) => useQuery({ queryKey: interviewKeys.session(id), queryFn: () => api.getSession(id) })

function useProfileMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: interviewKeys.profiles }) })
}

export const useCreateProfile = () => useProfileMutation(api.createProfile)
export const useDeleteProfile = () => useProfileMutation((id: number) => api.deleteProfile(id))

/** Session writes replace the cached session; AI calls also refresh today's token usage. */
function useSessionMutation<TArgs>(mutationFn: (args: TArgs) => Promise<InterviewSession>) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: (session) => {
      queryClient.setQueryData(interviewKeys.session(session.id), session)
      return Promise.all([
        queryClient.invalidateQueries({ queryKey: [...interviewKeys.sessions, 'list'] }),
        queryClient.invalidateQueries({ queryKey: interviewKeys.profiles }),
      ])
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: aiKeys.usage }),
  })
}

export const useStartSession = () => useSessionMutation(api.startSession)
export const useAnswerTurn = () => useSessionMutation(({ id, input }: { id: number; input: Parameters<typeof api.answerTurn>[1] }) => api.answerTurn(id, input))
export const useEndSession = () => useSessionMutation((id: number) => api.endSession(id))
export const useBuildReport = () => useSessionMutation((id: number) => api.buildReport(id))
