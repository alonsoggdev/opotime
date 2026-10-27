import type { UserTopic } from '../types'
import { importanceRank } from './importance'

export function sortedPlanTopics(topics: UserTopic[], goal: number, studyByBlocks: boolean): UserTopic[] {
  const todayStr = new Date().toISOString().slice(0, 10)

  const due    = topics.filter((t) => !t.next_review_at || t.next_review_at.slice(0, 10) <= todayStr)
  const notDue = topics.filter((t) => t.next_review_at && t.next_review_at.slice(0, 10) > todayStr)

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
    const byNumber = (a: UserTopic, b: UserTopic) => byImportance(a, b) || a.topic_number - b.topic_number
    const byUrgencyThenImportance = (a: UserTopic, b: UserTopic) => {
      const da = a.next_review_at?.slice(0, 10) ?? ''
      const db = b.next_review_at?.slice(0, 10) ?? ''
      return da !== db ? byUrgency(a, b) : byImportance(a, b) || byUrgency(a, b)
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
    return byImportance(a, b) || byUrgency(a, b)
  }

  return [...due.sort(blockAndImportance), ...notDue.sort(blockAndUrgency)].slice(0, goal)
}
