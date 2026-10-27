import { apiFetch } from './api'
import type { TestAttempt, TestDetail, TestMode, TestStats } from '../types'

export interface CreateTestPayload {
  mode: TestMode
  // Prueba tipo test (por defecto, la primera del proceso)
  exam_id?: number
  question_count: number
  duration_minutes?: number | null
  topic_ids?: number[]
  category_ids?: number[]
  include_untagged?: boolean
}

export interface CompleteTestPayload {
  answers: { question_id: number; option_ids: number[]; possible_option_ids: number[] }[]
}

export async function fetchTests(): Promise<{ tests: TestAttempt[]; total: number; stats: TestStats }> {
  return apiFetch('/tests')
}

export async function fetchTest(id: number): Promise<TestDetail> {
  return apiFetch(`/tests/${id}`)
}

export async function createTest(payload: CreateTestPayload): Promise<TestDetail> {
  return apiFetch('/tests', { method: 'POST', body: JSON.stringify(payload) })
}

export async function completeTest(id: number, payload: CompleteTestPayload): Promise<TestDetail> {
  return apiFetch(`/tests/${id}/complete`, { method: 'POST', body: JSON.stringify(payload) })
}

export async function deleteTest(id: number): Promise<void> {
  await apiFetch(`/tests/${id}`, { method: 'DELETE' })
}
