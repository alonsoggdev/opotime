import { apiFetch } from './api'
import type { CasePracticeConfig, Exam, ExamInclude, ExamStatus, ExamType, LanguageConfig, Process, TestBlockGroup } from '../types'

// Pruebas del proceso de oposición activo (la API las sigue llamando exams)

export interface ExamPayload {
  name?: string
  type?: ExamType
  description?: string | null
  exam_date?: string | null
  is_eliminatory?: boolean
  topics_per_draw?: number | null
  topics_to_develop?: number | null
  test_question_count?: number | null
  test_options_count?: number | null
  test_penalty?: number | null
  test_duration_minutes?: number | null
  test_block_distribution?: TestBlockGroup[] | null
  config?: CasePracticeConfig | LanguageConfig | null
  includes?: ExamInclude[]
  status?: ExamStatus
  result_score?: number | null
}

export interface CreateExamPayload extends ExamPayload {
  // Nombre del proceso si esta prueba lo crea (usuario sin proceso todavía)
  process_name?: string
}

export type UpdateExamPayload = ExamPayload

export interface ExamsResponse {
  process: Process | null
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

export async function updateExam(id: number, payload: UpdateExamPayload): Promise<{ exam: Exam }> {
  return apiFetch<{ exam: Exam }>(`/exams/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

// Los temas propios de la prueba pasan a moveTopicsTo (o a la primera que quede)
export async function deleteExam(id: number, moveTopicsTo?: number): Promise<{ deleted: number; topics_moved_to: number }> {
  return apiFetch(`/exams/${id}`, {
    method: 'DELETE',
    body: JSON.stringify(moveTopicsTo ? { move_topics_to: moveTopicsTo } : {}),
  })
}

export async function reorderExams(ids: number[]): Promise<{ exams: Exam[] }> {
  return apiFetch<{ exams: Exam[] }>('/exams/order', {
    method: 'PUT',
    body: JSON.stringify({ ids }),
  })
}

export interface UpdateProcessPayload {
  name?: string
  finished?: boolean
}

// Nueva convocatoria: copia las pruebas del proceso activo (sin fechas ni resultados) y les pasa el temario
export async function startNewProcess(name?: string): Promise<{ process: Process; exams: Exam[] }> {
  return apiFetch<{ process: Process; exams: Exam[] }>('/processes', {
    method: 'POST',
    body: JSON.stringify(name ? { name } : {}),
  })
}

export async function updateProcess(payload: UpdateProcessPayload): Promise<{ process: Process }> {
  return apiFetch<{ process: Process }>('/process', {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}
