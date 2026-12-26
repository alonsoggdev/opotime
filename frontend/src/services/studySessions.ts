import { apiFetch } from './api'
import type { StudySession } from '../types'

export async function startSession(payload: { pomodoro_enabled: boolean } & (
  | { topic_id: number }
  // La sesión de hoy completa, sin tema
  | { daily: true }
  // Sesión libre: lo que se estudie cuenta, pero no cambia la sesión de hoy
  | { free: true }
)): Promise<{ session: StudySession }> {
  return apiFetch<{ session: StudySession }>('/study-sessions', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function endSession(sessionId: number): Promise<{ session: StudySession }> {
  return apiFetch<{ session: StudySession }>(`/study-sessions/${sessionId}/end`, {
    method: 'POST',
  })
}

export interface StudyDay {
  date: string
  minutes: number
  sessions: number
}

// Minutos estudiados por día en el último año
export async function getStudyActivity(): Promise<{ days: StudyDay[] }> {
  return apiFetch<{ days: StudyDay[] }>('/study-sessions/activity')
}
