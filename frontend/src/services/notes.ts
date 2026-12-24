import { apiFetch } from './api'
import type {
  FailureProgress, NoteDoc, NoteMeta, NoteSearchResult, NoteSummary, SendFailuresResult, TopicNote,
} from '../types'

export async function fetchNotesSummary(): Promise<{ notes: NoteSummary[] }> {
  return apiFetch<{ notes: NoteSummary[] }>('/notes')
}

export async function searchNotes(query: string): Promise<{ results: NoteSearchResult[] }> {
  return apiFetch<{ results: NoteSearchResult[] }>(`/notes/search?q=${encodeURIComponent(query)}`)
}

export async function fetchNote(topicId: number): Promise<{ note: TopicNote; failure_progress?: Record<string, FailureProgress> }> {
  return apiFetch(`/notes/topics/${topicId}`)
}

export interface SaveNotePayload {
  content: NoteDoc
  revision: number
  // Sobrescribe aunque la nota haya cambiado desde otra ventana
  force?: boolean
}

// Con 409 lanza ApiError cuyo payload es { message, note } (la versión guardada en el servidor).
// keepalive permite terminar el guardado aunque se cierre la pestaña (límite del navegador: 64 KB).
export async function saveNote(
  topicId: number,
  payload: SaveNotePayload,
  options: { keepalive?: boolean } = {},
): Promise<{ note: NoteMeta }> {
  return apiFetch<{ note: NoteMeta }>(`/notes/topics/${topicId}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
    keepalive: options.keepalive,
  })
}

export async function sendFailuresToNotes(
  payload: { question_ids: number[]; test_id?: number },
): Promise<SendFailuresResult> {
  return apiFetch<SendFailuresResult>('/notes/failures', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}
