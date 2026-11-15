import { apiFetch } from './api'
import type { TopicReview, UserTopic } from '../types'

export async function createReview(payload: {
  topic_id: number
  session_id?: number
  performance_score: number
  source?: 'self' | 'academia'
}): Promise<{ review: TopicReview; user_topic: UserTopic }> {
  return apiFetch<{ review: TopicReview; user_topic: UserTopic }>('/topic-reviews', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function getTodayReviews(): Promise<Record<number, number>> {
  const data = await apiFetch<{ reviews: Record<string, number> }>('/topic-reviews/today')
  return Object.fromEntries(
    Object.entries(data.reviews).map(([k, v]) => [Number(k), v]),
  )
}

export interface ReviewHistoryEntry {
  reviewed_at: string
  performance_score: number
  interval_days: number
  source: string
}

// Todos los repasos del usuario por tema (cronológico), para dibujar la curva del olvido real
export async function getReviewHistory(): Promise<Record<number, ReviewHistoryEntry[]>> {
  const data = await apiFetch<{ history: Record<string, ReviewHistoryEntry[]> }>('/topic-reviews/history')
  return Object.fromEntries(Object.entries(data.history).map(([k, v]) => [Number(k), v]))
}
