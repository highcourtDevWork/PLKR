import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { AnswerInput, InterviewProfile, InterviewSession, InterviewSettings, InterviewTrack, Seniority } from '../types'

export type InterviewSetup = { track: InterviewTrack; seniority: Seniority } & InterviewSettings
export type ProfileInput = InterviewSetup & { name: string; target_date: string | null }

// Profiles
export async function listProfiles(): Promise<InterviewProfile[]> {
  const { data } = await http.get<{ data: InterviewProfile[] }>('/interview-profiles')
  return data.data
}

export async function createProfile(input: ProfileInput): Promise<InterviewProfile> {
  const { data } = await http.post<Resource<InterviewProfile>>('/interview-profiles', input)
  return data.data
}

export const deleteProfile = (id: number) => http.delete(`/interview-profiles/${id}`)

// Sessions
export async function listSessions(page = 1): Promise<Paginated<InterviewSession>> {
  const { data } = await http.get<Paginated<InterviewSession>>('/interview-sessions', { params: { page, per_page: 20 } })
  return data
}

export async function getSession(id: number): Promise<InterviewSession> {
  const { data } = await http.get<Resource<InterviewSession>>(`/interview-sessions/${id}`)
  return data.data
}

/** Starts an interview from a profile or a setup; the response holds the first question. */
export async function startSession(input: { profile_id: number } | InterviewSetup): Promise<InterviewSession> {
  const { data } = await http.post<Resource<InterviewSession>>('/interview-sessions', input)
  return data.data
}

export async function answerTurn(id: number, input: AnswerInput): Promise<InterviewSession> {
  const { data } = await http.post<Resource<InterviewSession>>(`/interview-sessions/${id}/answer`, input)
  return data.data
}

export async function endSession(id: number): Promise<InterviewSession> {
  const { data } = await http.post<Resource<InterviewSession>>(`/interview-sessions/${id}/end`)
  return data.data
}

export async function buildReport(id: number): Promise<InterviewSession> {
  const { data } = await http.post<Resource<InterviewSession>>(`/interview-sessions/${id}/report`)
  return data.data
}
