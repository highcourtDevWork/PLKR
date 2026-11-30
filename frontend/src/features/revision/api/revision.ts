import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { FlashcardPayload, NoteFlashcardsPayload } from '../schemas'
import type {
  EnrollResult,
  Flashcard,
  FlashcardFilters,
  ForecastDay,
  Queue,
  QueueScope,
  ReviewInput,
  ReviewOutcome,
  RevisionSummary,
  Schedule,
  ScheduleFilters,
} from '../types'

const filterParams = (filters: object) => {
  const params: Record<string, string | number> = {}
  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== '') params[`filter[${key}]`] = value as string | number
  }
  return params
}

// Flashcards
export async function listFlashcards({ page, ...filters }: FlashcardFilters): Promise<Paginated<Flashcard>> {
  const params: Record<string, string | number> = { per_page: 20, ...filterParams(filters) }
  if (page) params.page = page
  const { data } = await http.get<Paginated<Flashcard>>('/flashcards', { params })
  return data
}

export async function getFlashcard(id: number): Promise<Flashcard> {
  const { data } = await http.get<Resource<Flashcard>>(`/flashcards/${id}`)
  return data.data
}

export async function createFlashcard(input: FlashcardPayload): Promise<Flashcard> {
  const { data } = await http.post<Resource<Flashcard>>('/flashcards', input)
  return data.data
}

export async function updateFlashcard(id: number, input: Partial<FlashcardPayload>): Promise<Flashcard> {
  const { data } = await http.patch<Resource<Flashcard>>(`/flashcards/${id}`, input)
  return data.data
}

export const deleteFlashcard = (id: number) => http.delete(`/flashcards/${id}`)

export async function createNoteFlashcards(noteId: number, input: NoteFlashcardsPayload): Promise<Flashcard[]> {
  const { data } = await http.post<Resource<Flashcard[]>>(`/notes/${noteId}/flashcards`, input)
  return data.data
}

// Enrolling
/** `created` is false when the question was already in revision (200 instead of 201). */
export async function enrollQuestion(questionId: number): Promise<{ schedule: Schedule; created: boolean }> {
  const response = await http.post<Resource<Schedule>>(`/questions/${questionId}/revision`)
  return { schedule: response.data.data, created: response.status === 201 }
}

export async function enroll(input: { question_ids?: number[]; flashcard_ids?: number[] }): Promise<EnrollResult> {
  const { data } = await http.post<Resource<EnrollResult>>('/revision/enroll', input)
  return data.data
}

// Review session
export async function getQueue(scope: QueueScope): Promise<Queue> {
  const params: Record<string, number> = { limit: 50 }
  if (scope.topic_id) params.topic_id = scope.topic_id
  else if (scope.learning_path_id) params.learning_path_id = scope.learning_path_id
  const { data } = await http.get<Queue>('/revision/queue', { params })
  return data
}

export async function review(input: ReviewInput): Promise<ReviewOutcome> {
  const { data } = await http.post<Resource<ReviewOutcome>>('/revision/reviews', input)
  return data.data
}

export async function getSummary(): Promise<RevisionSummary> {
  const { data } = await http.get<Resource<RevisionSummary>>('/revision/summary')
  return data.data
}

export async function getForecast(): Promise<ForecastDay[]> {
  const { data } = await http.get<{ data: ForecastDay[]; meta: { timezone: string } }>('/revision/forecast')
  return data.data
}

// Schedules
export async function listSchedules({ page, sort, ...filters }: ScheduleFilters): Promise<Paginated<Schedule>> {
  const params: Record<string, string | number> = { per_page: 20, ...filterParams(filters) }
  if (sort) params.sort = sort
  if (page) params.page = page
  const { data } = await http.get<Paginated<Schedule>>('/revision/schedules', { params })
  return data
}

export async function updateSchedule(id: number, input: { is_suspended?: boolean; reset?: boolean }): Promise<Schedule> {
  const { data } = await http.patch<Resource<Schedule>>(`/revision/schedules/${id}`, input)
  return data.data
}

export const deleteSchedule = (id: number) => http.delete(`/revision/schedules/${id}`)
