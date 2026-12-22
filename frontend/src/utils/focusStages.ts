import type { DailySession, SessionTopic } from '../services/dailySession'

// Tareas de la sesión de hoy en el orden en que las guía el modo concentración. Se deducen del estado que
// calcula el servidor, así que avanza solo al corregir un test o puntuar un tema.
export type FocusStage = {
  // Identifica la tarea al darla por hecha o saltarla
  key: string
  step: 1 | 2 | 3
  title: string
  minutes: number | null
} & (
  | { kind: 'review' | 'closing' | 'day_test'; openTestId: number | null }
  | { kind: 'practice' }
  // rate: sin preguntas para un test, así que al terminar hay que ponerse nota
  | { kind: 'topic'; topic: SessionTopic; rate: boolean }
  | { kind: 'mistakes'; testId: number }
)

function topicStage(step: 1 | 2, topic: SessionTopic, rate: boolean, minutes: number | null): FocusStage {
  return { key: `topic-${topic.topic_id}`, step, kind: 'topic', title: `Tema ${topic.number}: ${topic.title}`, topic, rate, minutes }
}

export function focusStages(session: DailySession, done: string[]): FocusStage[] {
  const { review, calendar: day, closing, minutes } = session
  const stages: FocusStage[] = []

  if (review.status === 'pending' || review.status === 'in_progress') {
    stages.push({ key: 'review', step: 1, kind: 'review', title: 'Repaso mixto', minutes: minutes.review, openTestId: review.open_test_id })
  }
  for (const t of session.manual_reviews) {
    if (!t.studied) stages.push(topicStage(1, t, true, null))
  }

  if (day !== null && !session.rest && day.type !== 'nuevo' && day.status !== 'done' && day.status !== 'skipped') {
    if (day.type === 'caso_practico') {
      stages.push({ key: 'day', step: 2, kind: 'practice', title: day.label, minutes: minutes.new_topics })
    } else if (day.test) {
      stages.push({ key: 'day', step: 2, kind: 'day_test', title: day.label, minutes: null, openTestId: day.test.test_attempt_id })
    }
  }
  const fresh = session.new_topics.filter((t) => !t.studied)
  for (const t of fresh) {
    const perTopic = minutes.new_topics === null ? null : Math.round(minutes.new_topics / fresh.length)
    // Con preguntas, su nota sale del test de cierre
    stages.push(topicStage(2, t, t.available_questions === 0, perTopic))
  }
  for (const t of session.extra_topics) {
    if (!t.studied) stages.push(topicStage(2, t, true, null))
  }

  if (closing !== null && closing.status !== 'done') {
    stages.push({ key: 'closing', step: 3, kind: 'closing', title: 'Test de cierre', minutes: minutes.closing, openTestId: closing.open_test_id })
  }
  for (const t of session.mistakes.tests) {
    stages.push({
      key: `mistakes-${t.test_id}`, step: 3, kind: 'mistakes', testId: t.test_id, minutes: null,
      title: `Revisar ${t.count} ${t.count === 1 ? 'fallo' : 'fallos'}${t.mode === 'daily' ? ' del repaso' : ''}`,
    })
  }

  return stages.filter((s) => !done.includes(s.key))
}
