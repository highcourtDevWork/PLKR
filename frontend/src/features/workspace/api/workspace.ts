import { http } from '@/lib/http'
import type { Resource } from '@/types/api'
import type { CodeLanguage, CodeSolution, Diagram } from '../types'

// Diagrams
export async function listDiagrams(topicId: number): Promise<Diagram[]> {
  const { data } = await http.get<{ data: Diagram[] }>(`/topics/${topicId}/diagrams`)
  return data.data
}

export async function createDiagram(topicId: number, input: { title: string; source: string }): Promise<Diagram> {
  const { data } = await http.post<Resource<Diagram>>(`/topics/${topicId}/diagrams`, input)
  return data.data
}

export async function updateDiagram(id: number, input: { title?: string; source?: string }): Promise<Diagram> {
  const { data } = await http.patch<Resource<Diagram>>(`/diagrams/${id}`, input)
  return data.data
}

export const deleteDiagram = (id: number) => http.delete(`/diagrams/${id}`)

/** AI draft of a diagram; not saved. */
export async function draftDiagram(topicId: number, focus: string | null): Promise<{ source: string; generation_id: number }> {
  const { data } = await http.post<Resource<{ source: string; generation_id: number }>>(`/topics/${topicId}/diagrams/draft`, { focus })
  return data.data
}

// Code solutions
export async function listSolutions(topicId: number): Promise<CodeSolution[]> {
  const { data } = await http.get<{ data: CodeSolution[] }>(`/topics/${topicId}/code-solutions`)
  return data.data
}

type SolutionInput = { title: string; language: CodeLanguage; code: string }

export async function createSolution(topicId: number, input: SolutionInput): Promise<CodeSolution> {
  const { data } = await http.post<Resource<CodeSolution>>(`/topics/${topicId}/code-solutions`, input)
  return data.data
}

export async function updateSolution(id: number, input: Partial<SolutionInput>): Promise<CodeSolution> {
  const { data } = await http.patch<Resource<CodeSolution>>(`/code-solutions/${id}`, input)
  return data.data
}

export const deleteSolution = (id: number) => http.delete(`/code-solutions/${id}`)

/** AI review of the saved code (synchronous). */
export async function reviewSolution(id: number): Promise<CodeSolution> {
  const { data } = await http.post<Resource<CodeSolution>>(`/code-solutions/${id}/review`)
  return data.data
}
