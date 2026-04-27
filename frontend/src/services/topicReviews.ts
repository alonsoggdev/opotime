import { apiFetch } from './api'
import type { TopicReview, UserTopic } from '../types'

export async function createReview(payload: {
  topic_id: number
  session_id?: number
  performance_score: number
}): Promise<{ review: TopicReview; user_topic: UserTopic }> {
  return apiFetch<{ review: TopicReview; user_topic: UserTopic }>('/topic-reviews', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}
