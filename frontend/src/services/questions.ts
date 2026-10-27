import { apiFetch } from './api'
import type { Question } from '../types'

export interface QuestionOptionInput {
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

export async function fetchQuestions(): Promise<{ questions: Question[]; total: number }> {
  return apiFetch('/questions')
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
