import { apiFetch } from './api'
import type { Exam, ExamFormat, TestBlockGroup } from '../types'

export interface CreateExamPayload {
  name: string
  description?: string
  exam_date?: string
  topics_per_draw?: number
  topics_to_develop?: number
  exam_format?: ExamFormat
  test_question_count?: number | null
  test_options_count?: number | null
  test_penalty?: number | null
  test_duration_minutes?: number | null
  test_block_distribution?: TestBlockGroup[] | null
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
  exam_format?: ExamFormat
  test_question_count?: number | null
  test_options_count?: number | null
  test_penalty?: number | null
  test_duration_minutes?: number | null
  test_block_distribution?: TestBlockGroup[] | null
}

export async function updateExam(id: number, payload: UpdateExamPayload): Promise<{ exam: Exam }> {
  return apiFetch<{ exam: Exam }>(`/exams/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}
