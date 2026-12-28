import { apiFetch } from './api'
import type { Question, QuestionSummary } from '../types'

export interface QuestionOptionInput {
  // La opción que ya existía: conserva su ID, del que dependen los tests hechos
  option_id?: number
  text: string
  is_correct: boolean
}

export interface QuestionInput {
  statement: string
  // Prueba tipo test de la pregunta (importa en las que no tienen tema)
  exam_id?: number | null
  explanation?: string | null
  topic_id?: number | null
  category_id?: number | null
  options: QuestionOptionInput[]
}

export interface ImportQuestionsPayload {
  questions: QuestionInput[]
  // Se aplican a las preguntas que no traigan el suyo
  topic_id?: number | null
  category_id?: number | null
  exam_id?: number | null
}

export interface QuestionsPage {
  questions: Question[]
  total: number
  page: number
  has_more: boolean
}

export const QUESTIONS_PAGE_SIZE = 50

// Una página del banco, con el filtro y la búsqueda aplicados en el servidor
export async function fetchQuestions(params: { page: number; filter: string; search: string }): Promise<QuestionsPage> {
  const qs = new URLSearchParams({ page: String(params.page), per_page: String(QUESTIONS_PAGE_SIZE) })
  if (params.filter && params.filter !== 'all') qs.set('filter', params.filter)
  if (params.search) qs.set('search', params.search)
  return apiFetch(`/questions?${qs.toString()}`)
}

// Todo el banco en versión ligera: ids y clasificación, para contar sin descargar los enunciados
export async function fetchQuestionsSummary(): Promise<{ questions: QuestionSummary[]; total: number }> {
  return apiFetch('/questions/summary')
}

export async function createQuestion(payload: QuestionInput): Promise<{ question: Question }> {
  return apiFetch('/questions', { method: 'POST', body: JSON.stringify(payload) })
}

export async function updateQuestion(id: number, payload: Partial<QuestionInput>): Promise<{ question: Question }> {
  return apiFetch(`/questions/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}

export async function deleteQuestion(id: number): Promise<void> {
  await apiFetch(`/questions/${id}`, { method: 'DELETE' })
}

export async function deleteQuestionsBatch(ids: number[]): Promise<void> {
  await apiFetch('/questions', { method: 'DELETE', body: JSON.stringify({ ids }) })
}

export async function assignQuestions(
  ids: number[],
  topicId: number | null,
  categoryId: number | null,
): Promise<{ updated: number }> {
  return apiFetch('/questions/assign', {
    method: 'POST',
    body: JSON.stringify({ ids, topic_id: topicId, category_id: categoryId }),
  })
}

export async function importQuestions(payload: ImportQuestionsPayload): Promise<{ imported: number }> {
  return apiFetch('/questions/import', { method: 'POST', body: JSON.stringify(payload) })
}
