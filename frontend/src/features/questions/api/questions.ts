import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { QuestionPayload } from '../schemas'
import type { Question, QuestionFilters } from '../types'

export async function listQuestions({ page, ...filters }: QuestionFilters): Promise<Paginated<Question>> {
  const params: Record<string, string | number> = { per_page: 20 }
  if (page) params.page = page
  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== '') params[`filter[${key}]`] = value
  }
  const { data } = await http.get<Paginated<Question>>('/questions', { params })
  return data
}

export async function getQuestion(id: number): Promise<Question> {
  const { data } = await http.get<Resource<Question>>(`/questions/${id}`)
  return data.data
}

export async function createQuestion(input: QuestionPayload): Promise<Question> {
  const { data } = await http.post<Resource<Question>>('/questions', input)
  return data.data
}

export async function updateQuestion(id: number, input: Partial<QuestionPayload>): Promise<Question> {
  const { data } = await http.patch<Resource<Question>>(`/questions/${id}`, input)
  return data.data
}

export const deleteQuestion = (id: number) => http.delete(`/questions/${id}`)
