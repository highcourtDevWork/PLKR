/** GET /search (docs/api/notes.md#search). */
import type { NoteKind } from '@/features/notes/types'
import type { QuestionType } from '@/features/questions/types'

export interface SearchResults {
  notes: { id: number; title: string; kind: NoteKind; excerpt: string; topic_id: number | null }[]
  questions: { id: number; type: QuestionType; difficulty: number; excerpt: string }[]
  topics: { id: number; title: string; learning_path: { id: number; title: string } }[]
}
