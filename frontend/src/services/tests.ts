import { apiFetch } from './api'
import type { TestAttempt, TestDetail, TestMode, TestStats } from '../types'

export interface CreateTestPayload {
  mode: TestMode
  // Prueba tipo test (por defecto, la primera del proceso)
  exam_id?: number
  question_count: number
  duration_minutes?: number | null
  // El servidor recalcula el tiempo con las preguntas que tiene de verdad el test
  proportional_duration?: boolean
  topic_ids?: number[]
  category_ids?: number[]
  include_untagged?: boolean
  // Solo con mode 'topics': las preguntas más falladas o en blanco van primero, mezcladas con el resto del tema
  prioritize_failed?: boolean
}

export interface CompleteTestPayload {
  answers: { question_id: number; option_ids: number[]; possible_option_ids: number[] }[]
}

export const TESTS_PAGE_SIZE = 20

export interface TestsPage {
  tests: TestAttempt[]
  total: number
  page: number
  has_more: boolean
  // Solo en la primera página
  stats: TestStats | null
}

export async function fetchTests(page: number): Promise<TestsPage> {
  return apiFetch(`/tests?page=${page}&per_page=${TESTS_PAGE_SIZE}`)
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

export type AvailableTestsPayload = Omit<CreateTestPayload, 'question_count' | 'duration_minutes' | 'proportional_duration' | 'prioritize_failed'>

export async function fetchAvailableQuestions(payload: AvailableTestsPayload): Promise<number> {
  const res = await apiFetch<{ available: number }>('/tests/available', { method: 'POST', body: JSON.stringify(payload) })
  return res.available
}
