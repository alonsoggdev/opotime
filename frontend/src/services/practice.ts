import { apiFetch } from './api'
import type { LanguageSkill, PracticeSession, PracticeStats } from '../types'

export interface PracticeResponse {
  sessions: PracticeSession[]
  stats: PracticeStats
}

export interface CreatePracticePayload {
  exam_id: number
  title?: string
  skill?: LanguageSkill | null
  duration_minutes?: number | null
  score?: number | null
  notes?: string
  // Temas trabajados con su autoevaluación 0–10 (medios puntos) (actualizan el SM-2)
  topics?: { topic_id: number; score: number }[]
}

export async function fetchPractice(examId: number): Promise<PracticeResponse> {
  return apiFetch<PracticeResponse>(`/practice?exam_id=${examId}`)
}

export async function createPractice(payload: CreatePracticePayload): Promise<{ session: PracticeSession }> {
  return apiFetch<{ session: PracticeSession }>('/practice', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function deletePractice(id: number): Promise<void> {
  await apiFetch(`/practice/${id}`, { method: 'DELETE' })
}
