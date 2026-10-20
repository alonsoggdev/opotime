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
