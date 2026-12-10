import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { aiKeys } from '@/features/ai/hooks/useAi'
import * as api from '../api/weekend'
import type { WeeklyPlan } from '../types'

export const weekendKeys = {
  all: ['weekly-plans'] as const,
  current: ['weekly-plans', 'current'] as const,
  list: (page: number) => ['weekly-plans', 'list', page] as const,
  plan: (id: number) => ['weekly-plans', 'detail', id] as const,
}

export const useCurrentWeek = () => useQuery({ queryKey: weekendKeys.current, queryFn: api.getCurrentWeek })

export const usePlans = (page: number) =>
  useQuery({ queryKey: weekendKeys.list(page), queryFn: () => api.listPlans(page), placeholderData: keepPreviousData })

export const usePlan = (id: number) => useQuery({ queryKey: weekendKeys.plan(id), queryFn: () => api.getPlan(id) })

/** Every plan change refreshes the current week, the history and the plan pages. */
function usePlanMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: weekendKeys.all }) })
}

export const useCreatePlan = () => usePlanMutation((pathIds: number[]) => api.createPlan(pathIds))
export const useDeletePlan = () => usePlanMutation((id: number) => api.deletePlan(id))
export const useStartAssessment = () => usePlanMutation((id: number) => api.startAssessment(id))
export const useCompletePlan = () => usePlanMutation((id: number) => api.completePlan(id))

/** The AI coach also spends tokens, so the usage shown in settings refreshes too. */
export function useCoachPlan() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => api.coachPlan(id),
    onSuccess: (plan: WeeklyPlan) => {
      queryClient.setQueryData(weekendKeys.plan(plan.id), plan)
      return Promise.all([
        queryClient.invalidateQueries({ queryKey: weekendKeys.all }),
        queryClient.invalidateQueries({ queryKey: aiKeys.usage }),
      ])
    },
  })
}
