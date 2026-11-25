import { apiFetch } from './api'
import type { TopicCategory } from '../types'

export async function fetchTopicCategories(): Promise<{ categories: TopicCategory[]; total: number }> {
  return apiFetch<{ categories: TopicCategory[]; total: number }>('/topic-categories')
}

export async function createTopicCategory(name: string): Promise<{ category: TopicCategory }> {
  return apiFetch<{ category: TopicCategory }>('/topic-categories', {
    method: 'POST',
    body: JSON.stringify({ name }),
  })
}
