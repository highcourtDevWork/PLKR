import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { DailyWords, PracticeKind, PracticePrompt, PracticeSubmission, SubmissionInput, VocabularyDomain, VocabularyStatus, VocabularyWord } from '../types'

export interface VocabularyFilters {
  domain?: VocabularyDomain
  status?: VocabularyStatus | 'unseen'
  q?: string
  page: number
}

export async function getDailyWords(): Promise<DailyWords> {
  const { data } = await http.get<DailyWords>('/english/daily-words')
  return data
}

export async function listVocabulary({ page, ...filters }: VocabularyFilters): Promise<Paginated<VocabularyWord>> {
  const params: Record<string, string | number> = { page, per_page: 20 }
  for (const [key, value] of Object.entries(filters)) if (value) params[`filter[${key}]`] = value
  const { data } = await http.get<Paginated<VocabularyWord>>('/vocabulary', { params })
  return data
}

export async function setWordStatus(id: number, status: 'learning' | 'known'): Promise<VocabularyWord> {
  const { data } = await http.patch<Resource<VocabularyWord>>(`/vocabulary/${id}/status`, { status })
  return data.data
}

export async function listPrompts(kind: PracticeKind): Promise<PracticePrompt[]> {
  const { data } = await http.get<{ data: PracticePrompt[] }>('/practice-prompts', { params: { 'filter[kind]': kind } })
  return data.data
}

export async function listSubmissions(page: number): Promise<Paginated<PracticeSubmission>> {
  const { data } = await http.get<Paginated<PracticeSubmission>>('/practice-submissions', { params: { page, per_page: 10 } })
  return data
}

export async function getSubmission(id: number): Promise<PracticeSubmission> {
  const { data } = await http.get<Resource<PracticeSubmission>>(`/practice-submissions/${id}`)
  return data.data
}

/** Saves the text; no AI call. */
export async function createSubmission(input: SubmissionInput): Promise<PracticeSubmission> {
  const { data } = await http.post<Resource<PracticeSubmission>>('/practice-submissions', input)
  return data.data
}

export async function requestFeedback(id: number): Promise<PracticeSubmission> {
  const { data } = await http.post<Resource<PracticeSubmission>>(`/practice-submissions/${id}/feedback`)
  return data.data
}
