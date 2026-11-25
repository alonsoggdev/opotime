import { apiFetch } from './api'
import type { MockExam } from '../types'

export interface CreateMockExamPayload {
  topic_ids: number[]
  topics_per_draw: number
  topics_to_develop: number
  duration_minutes: number
  exam_id?: number
}

export interface CompleteMockExamPayload {
  results: {
    topic_id: number
    was_developed: boolean
    performance_score?: number
  }[]
}

export async function fetchMockExams(): Promise<{ mock_exams: MockExam[]; total: number }> {
  return apiFetch('/mock-exams')
}

export async function createMockExam(payload: CreateMockExamPayload): Promise<{ mock_exam: MockExam }> {
  return apiFetch('/mock-exams', { method: 'POST', body: JSON.stringify(payload) })
}

export async function completeMockExam(
  id: number,
  payload: CompleteMockExamPayload,
): Promise<{ mock_exam: MockExam }> {
  return apiFetch(`/mock-exams/${id}/complete`, { method: 'POST', body: JSON.stringify(payload) })
}
