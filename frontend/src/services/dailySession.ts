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
}

export interface StudyTopic extends SessionTopic {
  studied: boolean
  has_notes: boolean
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
  extra_topics: StudyTopic[]
  closing: { status: 'pending' | 'in_progress' | 'done'; question_count: number; open_test_id: number | null } | null
  mistakes: { count: number; tests: { test_id: number; mode: TestMode; count: number }[] }
  done: boolean
}

export function fetchDailySession(): Promise<DailySession> {
  return apiFetch<DailySession>('/daily-session')
}

export function createSessionTest(kind: 'review' | 'closing'): Promise<{ test_id: number }> {
  return apiFetch<{ test_id: number }>(`/daily-session/${kind}-test`, { method: 'POST' })
}

// topicIds: la lista completa de temas de hoy, en orden. Devuelve la sesión ya cambiada.
export function setSessionTopics(topicIds: number[]): Promise<DailySession> {
  return apiFetch<DailySession>('/daily-session/topics', { method: 'PUT', body: JSON.stringify({ topic_ids: topicIds }) })
}
