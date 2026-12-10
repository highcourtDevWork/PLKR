import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { CurrentWeek, WeeklyPlan } from '../types'

export async function getCurrentWeek(): Promise<CurrentWeek> {
  const { data } = await http.get<CurrentWeek>('/weekly-plans/current')
  return data
}

export async function listPlans(page = 1): Promise<Paginated<WeeklyPlan>> {
  const { data } = await http.get<Paginated<WeeklyPlan>>('/weekly-plans', { params: { page, per_page: 20 } })
  return data
}

export async function getPlan(id: number): Promise<WeeklyPlan> {
  const { data } = await http.get<Resource<WeeklyPlan>>(`/weekly-plans/${id}`)
  return data.data
}

export async function createPlan(learningPathIds: number[]): Promise<WeeklyPlan> {
  const { data } = await http.post<Resource<WeeklyPlan>>('/weekly-plans', { learning_path_ids: learningPathIds })
  return data.data
}

export const deletePlan = (id: number) => http.delete(`/weekly-plans/${id}`)

/** Starts the weekly assessment, or returns the one still running. */
export async function startAssessment(id: number): Promise<{ attempt_id: number }> {
  const { data } = await http.post<Resource<{ attempt_id: number }>>(`/weekly-plans/${id}/assessment`)
  return data.data
}

export async function completePlan(id: number): Promise<WeeklyPlan> {
  const { data } = await http.post<Resource<WeeklyPlan>>(`/weekly-plans/${id}/complete`)
  return data.data
}

export async function coachPlan(id: number): Promise<WeeklyPlan> {
  const { data } = await http.post<Resource<WeeklyPlan>>(`/weekly-plans/${id}/coach`)
  return data.data
}
