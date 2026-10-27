import { apiFetch } from './api'
import type { TopicImportance, TopicsResponse, UserTopic } from '../types'

export interface CreateTopicPayload {
  title: string
  topic_number?: number
  category_id?: number | null
  category?: string
  description?: string
  importance?: TopicImportance | null
  // Prueba dueña del tema (por defecto, la primera del proceso)
  exam_id?: number | null
}

export interface CreateTopicsBatchPayload {
  topics: CreateTopicPayload[]
  // Prueba por defecto para todos los temas del lote
  exam_id?: number
}

export interface UpdateTopicPayload {
  title?: string
  topic_number?: number
  category_id?: number | null
  category?: string | null
  importance?: TopicImportance | null
  exam_id?: number
}

export async function fetchTopics(): Promise<TopicsResponse> {
  return apiFetch<TopicsResponse>('/topics')
}

export async function createTopic(payload: CreateTopicPayload): Promise<{ user_topic: UserTopic }> {
  return apiFetch<{ user_topic: UserTopic }>('/topics', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function createTopicsBatch(
  payload: CreateTopicsBatchPayload,
): Promise<{ user_topics: UserTopic[]; total: number }> {
  return apiFetch<{ user_topics: UserTopic[]; total: number }>('/topics', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function updateTopic(
  id: number,
  payload: UpdateTopicPayload,
): Promise<{ user_topic: UserTopic }> {
  return apiFetch<{ user_topic: UserTopic }>(`/topics/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export async function deleteTopic(id: number): Promise<void> {
  await apiFetch<unknown>(`/topics/${id}`, { method: 'DELETE' })
}

export async function deleteTopicsBatch(ids: number[]): Promise<{ deleted: number }> {
  return apiFetch<{ deleted: number }>('/topics', {
    method: 'DELETE',
    body: JSON.stringify({ ids }),
  })
}

export async function deleteAllTopics(): Promise<{ deleted: number }> {
  return apiFetch<{ deleted: number }>('/topics', {
    method: 'DELETE',
    body: JSON.stringify({ all: true }),
  })
}
