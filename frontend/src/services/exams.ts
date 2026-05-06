import { apiFetch } from './api'
import type { Exam } from '../types'

export interface CreateExamPayload {
  name: string
  description?: string
  exam_date?: string
  topics_per_draw?: number
  topics_to_develop?: number
}

export interface ExamsResponse {
  exams: Exam[]
  total: number
}

export async function fetchExams(): Promise<ExamsResponse> {
  return apiFetch<ExamsResponse>('/exams')
}

export async function createExam(payload: CreateExamPayload): Promise<{ exam: Exam }> {
  return apiFetch<{ exam: Exam }>('/exams', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export interface UpdateExamPayload {
  name?: string
  exam_date?: string | null
  topics_per_draw?: number | null
  topics_to_develop?: number | null
}

export async function updateExam(id: number, payload: UpdateExamPayload): Promise<{ exam: Exam }> {
  return apiFetch<{ exam: Exam }>(`/exams/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}
