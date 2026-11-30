import { http } from '@/lib/http'
import type { Paginated, Resource } from '@/types/api'
import type { AiConversation, AiGeneration, AiMessage, AiPurpose, AiUsage, ExplainLevel, ExplainResult, GenerationRequest } from '../types'

export async function getUsage(): Promise<AiUsage> {
  const { data } = await http.get<Resource<AiUsage>>('/ai/usage')
  return data.data
}

export async function explain(input: { topic_id?: number; text?: string; level: ExplainLevel; save_as_note?: boolean }): Promise<ExplainResult> {
  const { data } = await http.post<Resource<ExplainResult>>('/ai/explain', input)
  return data.data
}

// Conversations
export async function listConversations(): Promise<Paginated<AiConversation>> {
  const { data } = await http.get<Paginated<AiConversation>>('/ai/conversations', { params: { per_page: 100 } })
  return data
}

export async function getConversation(id: number): Promise<AiConversation> {
  const { data } = await http.get<Resource<AiConversation>>(`/ai/conversations/${id}`)
  return data.data
}

export interface ConversationPayload {
  purpose: AiPurpose
  context_type?: 'topic' | 'note'
  context_id?: number
}

export async function createConversation(input: ConversationPayload): Promise<AiConversation> {
  const { data } = await http.post<Resource<AiConversation>>('/ai/conversations', input)
  return data.data
}

export async function renameConversation(id: number, title: string): Promise<AiConversation> {
  const { data } = await http.patch<Resource<AiConversation>>(`/ai/conversations/${id}`, { title })
  return data.data
}

export const deleteConversation = (id: number) => http.delete(`/ai/conversations/${id}`)

export async function sendMessage(conversationId: number, content: string): Promise<{ user_message: AiMessage; assistant_message: AiMessage }> {
  const { data } = await http.post<Resource<{ user_message: AiMessage; assistant_message: AiMessage }>>(`/ai/conversations/${conversationId}/messages`, { content })
  return data.data
}

// Generations
export async function createGeneration(input: GenerationRequest): Promise<AiGeneration> {
  const { data } = await http.post<Resource<AiGeneration>>('/ai/generations', input)
  return data.data
}

export async function getGeneration(id: number): Promise<AiGeneration> {
  const { data } = await http.get<Resource<AiGeneration>>(`/ai/generations/${id}`)
  return data.data
}
