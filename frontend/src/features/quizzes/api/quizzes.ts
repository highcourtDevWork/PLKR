import type { AiGeneration } from '@/features/ai/types'
import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { QuizSettingsPayload } from '../schemas'
import type { Quiz, QuizAttempt, QuizAttemptDetail } from '../types'

type SavedQuizPayload = QuizSettingsPayload & { title: string }

// Saved quizzes
export async function listQuizzes(): Promise<Quiz[]> {
  const { data } = await http.get<{ data: Quiz[] }>('/quizzes')
  return data.data
}

export async function createQuiz(input: SavedQuizPayload): Promise<Quiz> {
  const { data } = await http.post<Resource<Quiz>>('/quizzes', input)
  return data.data
}

export async function updateQuiz(id: number, input: SavedQuizPayload): Promise<Quiz> {
  const { data } = await http.patch<Resource<Quiz>>(`/quizzes/${id}`, input)
  return data.data
}

export const deleteQuiz = (id: number) => http.delete(`/quizzes/${id}`)

// Attempts
export async function startAttempt(input: { quiz_id: number } | (QuizSettingsPayload & { title?: string })): Promise<QuizAttemptDetail> {
  const { data } = await http.post<Resource<QuizAttemptDetail>>('/quiz-attempts', input)
  return data.data
}

export async function listAttempts(page = 1): Promise<Paginated<QuizAttempt>> {
  const { data } = await http.get<Paginated<QuizAttempt>>('/quiz-attempts', { params: { page, per_page: 20 } })
  return data
}

export async function getAttempt(id: number): Promise<QuizAttemptDetail> {
  const { data } = await http.get<Resource<QuizAttemptDetail>>(`/quiz-attempts/${id}`)
  return data.data
}

export interface SavedAnswer {
  question_id: number
  selected_option_ids: number[]
  answer_text: string | null
  answered_at: string | null
}

export async function saveAnswer(
  attemptId: number,
  questionId: number,
  input: { selected_option_ids?: number[]; answer_text?: string | null },
): Promise<SavedAnswer> {
  const { data } = await http.put<Resource<SavedAnswer>>(`/quiz-attempts/${attemptId}/answers/${questionId}`, input)
  return data.data
}

export async function submitAttempt(id: number): Promise<QuizAttemptDetail> {
  const { data } = await http.post<Resource<QuizAttemptDetail>>(`/quiz-attempts/${id}/submit`)
  return data.data
}

export async function selfGrade(attemptId: number, questionId: number, score: 0 | 0.5 | 1): Promise<QuizAttemptDetail> {
  const { data } = await http.post<Resource<QuizAttemptDetail>>(`/quiz-attempts/${attemptId}/answers/${questionId}/self-grade`, { score })
  return data.data
}

/** Queues AI grading of the answered written answers without a score (202, an `evaluation` generation). */
export async function aiGrade(attemptId: number): Promise<AiGeneration> {
  const { data } = await http.post<Resource<AiGeneration>>(`/quiz-attempts/${attemptId}/ai-grade`)
  return data.data
}
