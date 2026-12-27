import type { DailySession, SessionTopic, StudyTopic } from '../services/dailySession'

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
  // Test del tema que se acaba de estudiar, si hoy hay varios
  | { kind: 'topic_test'; topicId: number; openTestId: number | null }
  | { kind: 'practice' }
  // rate: sin preguntas para un test, así que al terminar hay que ponerse nota
  | { kind: 'topic'; topic: SessionTopic; rate: boolean }
  | { kind: 'mistakes'; testId: number }
)

function topicStage(step: 1 | 2, topic: SessionTopic, minutes: number | null): FocusStage {
  return { key: `topic-${topic.topic_id}`, step, kind: 'topic', title: `Tema ${topic.number}: ${topic.title}`, topic, rate: topic.self_rated, minutes }
}

// De qué test son unos fallos, si ayuda a distinguirlo
export function mistakesOrigin(test: DailySession['mistakes']['tests'][number]): string {
  if (test.mode === 'daily') return ' del repaso'
  return test.topic_number === null ? '' : ` del tema ${test.topic_number}`
}

export function focusStages(session: DailySession, done: string[]): FocusStage[] {
  const { review, calendar: day, closing, minutes } = session
  const stages: FocusStage[] = []

  if (review.status === 'pending' || review.status === 'in_progress') {
    stages.push({ key: 'review', step: 1, kind: 'review', title: 'Repaso mixto', minutes: minutes.review, openTestId: review.open_test_id })
  }
  for (const t of session.manual_reviews) {
    if (!t.studied) stages.push(topicStage(1, t, null))
  }

  const fresh = session.new_topics.filter((t) => !t.studied)
  const readers = session.review_topics.length + session.new_topics.length
  const perTopic = minutes.new_topics === null || readers === 0 ? null : Math.round(minutes.new_topics / readers)
  const pushTopic = (t: StudyTopic, reading: number | null) => {
    // Con su test ya empezado, está leído
    if (!t.studied && t.test?.status !== 'in_progress') stages.push(topicStage(2, t, reading))
    if (t.test !== null && t.test.status !== 'done') {
      stages.push({
        key: `test-${t.topic_id}`, step: 2, kind: 'topic_test', title: `Test del tema ${t.number}: ${t.title}`,
        topicId: t.topic_id, minutes: t.test.minutes, openTestId: t.test.open_test_id,
      })
    }
  }
  // Repaso semanal o de bloque: apuntes y test de cada tema, y después el que los mezcla. Si el día también tiene temas
  // nuevos, van antes que los de repaso, y los mezcla el cierre.
  const mixed = day?.type === 'nuevo'
  if (!mixed) for (const t of session.review_topics) pushTopic(t, perTopic)

  if (day !== null && !session.rest && day.type !== 'nuevo' && day.status !== 'done' && day.status !== 'skipped') {
    if (day.type === 'caso_practico') {
      stages.push({ key: 'day', step: 2, kind: 'practice', title: day.label, minutes: minutes.new_topics })
    } else if (day.test) {
      stages.push({ key: 'day', step: 2, kind: 'day_test', title: session.review_topics.length > 1 ? `${day.label}: test de todos los temas` : day.label, minutes: null, openTestId: day.test.test_attempt_id })
    }
  }
  for (const t of session.new_topics) pushTopic(t, fresh.includes(t) ? perTopic : null)
  if (mixed) for (const t of session.review_topics) pushTopic(t, perTopic)
  for (const t of session.extra_topics) pushTopic(t, null)

  if (closing !== null && closing.status !== 'done') {
    stages.push({ key: 'closing', step: 3, kind: 'closing', title: 'Test de cierre', minutes: minutes.closing, openTestId: closing.open_test_id })
  }
  for (const t of session.mistakes.tests) {
    stages.push({
      key: `mistakes-${t.test_id}`, step: 3, kind: 'mistakes', testId: t.test_id, minutes: null,
      title: `Revisar ${t.count} ${t.count === 1 ? 'fallo' : 'fallos'}${mistakesOrigin(t)}`,
    })
  }

  return stages.filter((s) => !done.includes(s.key))
}

// Bloque de trabajo al que pertenece una tarea. Entre un tema y su test no se descansa; entre bloques, sí.
export function focusBlock(session: DailySession, stage: FocusStage): string {
  switch (stage.kind) {
    case 'topic_test':
      return `topic-${stage.topicId}`
    case 'topic': {
      // Con un solo tema, su test es el de cierre
      const { closing } = session
      const testedInClosing = stage.step === 2 && !stage.rate && closing?.topic_ids.length === 1 && closing.topic_ids[0] === stage.topic.topic_id
      return testedInClosing ? 'closing' : stage.key
    }
    case 'mistakes':
      return 'closing'
    default:
      return stage.key
  }
}

// Si el bloque se ha terminado de verdad (no saltado, ni quitado de la sesión)
export function isBlockDone(session: DailySession, block: string, done: string[]): boolean {
  if (block === 'review') return session.review.status === 'done'
  if (block === 'closing') return session.closing?.status === 'done'
  if (block === 'day') return session.calendar?.status === 'done'
  const topic = [...session.new_topics, ...session.review_topics, ...session.extra_topics].find((t) => block === `topic-${t.topic_id}`)
  if (topic) return (topic.studied || done.includes(block)) && (topic.test === null || topic.test.status === 'done')
  return session.manual_reviews.some((t) => block === `topic-${t.topic_id}`)
}
