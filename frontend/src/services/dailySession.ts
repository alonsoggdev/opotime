import { apiFetch } from './api'
import type { TestMode } from '../types'
import type { PlanDay } from './studyPlan'

export interface SessionTopic {
  topic_id: number
  number: number
  title: string
  block: string | null
  days_overdue: number
  available_questions: number
  // Sin preguntas suficientes para un test: la nota se la pone el opositor
  self_rated: boolean
}

export interface StudyTopic extends SessionTopic {
  studied: boolean
  has_notes: boolean
  // Test que se hace al terminar de estudiarlo; null si no tiene preguntas o es el único de hoy (vale el de cierre)
  test: { status: 'pending' | 'in_progress' | 'done'; question_count: number; open_test_id: number | null; minutes: number } | null
}

// Sesión de estudio de hoy, tal como la calcula el servidor (DailySessionService)
export interface DailySession {
  date: string
  rest: boolean
  calendar: PlanDay | null
  minutes: {
    available: number | null
    // 'today' = indicado solo para hoy; 'weekday' = el habitual de este día de la semana
    source: 'today' | 'weekday' | null
    review: number
    closing: number
    // Para leer: temas nuevos o los apuntes de los que se repasan hoy
    new_topics: number | null
  }
  // Repaso mixto. question_count y topics son los del test en curso o del siguiente que se crearía
  review: {
    status: 'none' | 'pending' | 'in_progress' | 'done'
    question_count: number
    failed_questions: number
    topics: (SessionTopic & { questions: number })[]
    deferred: number
    open_test_id: number | null
    completed: { test_id: number; score: number; question_count: number; correct: number }[]
  }
  // Temas que tocan y no tienen preguntas: se repasan leyendo y se puntúan a mano
  manual_reviews: (SessionTopic & { studied: boolean })[]
  new_topics: StudyTopic[]
  // Temas del repaso semanal o de bloque: apuntes y test de cada uno, antes del test del día que los mezcla
  review_topics: StudyTopic[]
  extra_topics: StudyTopic[]
  closing: { status: 'pending' | 'in_progress' | 'done'; question_count: number; open_test_id: number | null; topic_ids: number[] } | null
  mistakes: { count: number; tests: { test_id: number; mode: TestMode; count: number; topic_number: number | null }[] }
  done: boolean
}

export function fetchDailySession(): Promise<DailySession> {
  return apiFetch<DailySession>('/daily-session')
}

// Repaso mixto, cierre o test de un tema de hoy
export type SessionTestTarget = 'review' | 'closing' | { topicId: number }

export function createSessionTest(target: SessionTestTarget): Promise<{ test_id: number }> {
  return typeof target === 'string'
    ? apiFetch<{ test_id: number }>(`/daily-session/${target}-test`, { method: 'POST' })
    : apiFetch<{ test_id: number }>('/daily-session/topic-test', { method: 'POST', body: JSON.stringify({ topic_id: target.topicId }) })
}

// Sesión libre: test del tema estudiado (20 preguntas) o, con varios, el final (10 por tema, 30 como mucho)
export function createFreeTest(topicIds: number[]): Promise<{ test_id: number }> {
  return apiFetch<{ test_id: number }>('/daily-session/free-test', { method: 'POST', body: JSON.stringify({ topic_ids: topicIds }) })
}

// topicIds: la lista completa de temas de hoy, en orden. Devuelve la sesión ya cambiada.
export function setSessionTopics(topicIds: number[]): Promise<DailySession> {
  return apiFetch<DailySession>('/daily-session/topics', { method: 'PUT', body: JSON.stringify({ topic_ids: topicIds }) })
}
