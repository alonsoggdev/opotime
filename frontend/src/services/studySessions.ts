import { apiFetch } from './api'
import type { StudySession } from '../types'

export async function startSession(payload: {
  topic_id: number
  pomodoro_enabled: boolean
}): Promise<{ session: StudySession }> {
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
