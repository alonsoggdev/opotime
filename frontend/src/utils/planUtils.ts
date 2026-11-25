import type { Exam, UserTopic } from '../types'
import { importanceRank } from './importance'

export interface TopicDeadline {
  date: string
  eliminatory: boolean
}

function isPendingExam(exam: Exam, today: string): boolean {
  return exam.status === 'pending' && (!exam.exam_date || exam.exam_date >= today)
}

// Fecha límite de cada tema: la prueba pendiente con fecha más cercana cuyo temario lo incluye
// (a igual fecha, la eliminatoria). Mismo criterio que ProcessService::topicDeadlines().
export function topicDeadlines(exams: Exam[]): Map<number, TopicDeadline> {
  const today = new Date().toISOString().slice(0, 10)
  const map = new Map<number, TopicDeadline>()
  for (const exam of exams) {
    if (!isPendingExam(exam, today) || !exam.exam_date) continue
    for (const id of exam.effective_topic_ids) {
      const current = map.get(id)
      if (!current || exam.exam_date < current.date || (exam.exam_date === current.date && exam.is_eliminatory)) {
        map.set(id, { date: exam.exam_date, eliminatory: exam.is_eliminatory })
      }
    }
  }
  return map
}

// Temas que ya no entran en ninguna prueba pendiente. Si no queda ninguna pendiente, ninguno.
export function retiredTopicIds(exams: Exam[]): Set<number> {
  const today = new Date().toISOString().slice(0, 10)
  const pending = exams.filter((e) => isPendingExam(e, today))
  if (pending.length === 0) return new Set()
  const active = new Set(pending.flatMap((e) => e.effective_topic_ids))
  return new Set(exams.flatMap((e) => e.effective_topic_ids).filter((id) => !active.has(id)))
}

// Plan del día. Con pruebas: fuera los temas de pruebas ya hechas, y primero los de la prueba más
// cercana; después importancia y urgencia SM-2 (o bloque, en modo bloques).
export function sortedPlanTopics(topics: UserTopic[], goal: number, studyByBlocks: boolean, exams: Exam[] = []): UserTopic[] {
  const todayStr = new Date().toISOString().slice(0, 10)

  const retired = retiredTopicIds(exams)
  const active = topics.filter((t) => !retired.has(Number(t.topic_id)))
  const pool = active.length > 0 ? active : topics

  const due    = pool.filter((t) => !t.next_review_at || t.next_review_at.slice(0, 10) <= todayStr)
  const notDue = pool.filter((t) => t.next_review_at && t.next_review_at.slice(0, 10) > todayStr)

  // Prueba más cercana primero (sin fecha = al final); a igual fecha, la eliminatoria
  const deadlines = topicDeadlines(exams)
  const byDeadline = (a: UserTopic, b: UserTopic) => {
    const da = deadlines.get(Number(a.topic_id))
    const db = deadlines.get(Number(b.topic_id))
    const cmp = (da?.date ?? '9999-12-31').localeCompare(db?.date ?? '9999-12-31')
    return cmp !== 0 ? cmp : Number(db?.eliminatory ?? false) - Number(da?.eliminatory ?? false)
  }

  // Más importante primero (sin importancia indicada = media)
  const byImportance = (a: UserTopic, b: UserTopic) => importanceRank(b) - importanceRank(a)

  // Ordenación SM-2 pura (dentro de cada tier: más urgente primero)
  const byUrgency = (a: UserTopic, b: UserTopic) => {
    if (!a.next_review_at && !b.next_review_at) return a.topic_number - b.topic_number
    if (!a.next_review_at) return -1
    if (!b.next_review_at) return 1
    const diff = new Date(a.next_review_at).getTime() - new Date(b.next_review_at).getTime()
    return diff !== 0 ? diff : a.topic_number - b.topic_number
  }

  if (!studyByBlocks) {
    // Modo inteligente: SM-2 puro sin restricciones de bloque
    // Pendientes: los importantes primero; próximos: por urgencia, desempatando por importancia
    const byNumber = (a: UserTopic, b: UserTopic) => byDeadline(a, b) || byImportance(a, b) || a.topic_number - b.topic_number
    const byUrgencyThenImportance = (a: UserTopic, b: UserTopic) => {
      const da = a.next_review_at?.slice(0, 10) ?? ''
      const db = b.next_review_at?.slice(0, 10) ?? ''
      return da !== db ? byUrgency(a, b) : byDeadline(a, b) || byImportance(a, b) || byUrgency(a, b)
    }
    return [...due.sort(byNumber), ...notDue.sort(byUrgencyThenImportance)].slice(0, goal)
  }

  // Modo bloques: elige el bloque con más temas pendientes (SM-2),
  // y dentro de cada bloque ordena también por urgencia SM-2.
  const blockDue = new Map<string | null, number>()
  for (const t of due) {
    if (t.status !== 'not_started') {
      const key = t.category ?? null
      blockDue.set(key, (blockDue.get(key) ?? 0) + 1)
    }
  }
  const sorted = [...blockDue.entries()].sort((a, b) => b[1] - a[1])
  const blockPriority = new Map<string | null, number>(sorted.map(([k], i) => [k, i]))

  const blockAndUrgency = (a: UserTopic, b: UserTopic) => {
    const pa = blockPriority.get(a.category ?? null) ?? 999
    const pb = blockPriority.get(b.category ?? null) ?? 999
    if (pa !== pb) return pa - pb
    return byUrgency(a, b)
  }

  // Pendientes: dentro de cada bloque, los importantes primero
  const blockAndImportance = (a: UserTopic, b: UserTopic) => {
    const pa = blockPriority.get(a.category ?? null) ?? 999
    const pb = blockPriority.get(b.category ?? null) ?? 999
    if (pa !== pb) return pa - pb
    return byDeadline(a, b) || byImportance(a, b) || byUrgency(a, b)
  }

  return [...due.sort(blockAndImportance), ...notDue.sort(blockAndUrgency)].slice(0, goal)
}
