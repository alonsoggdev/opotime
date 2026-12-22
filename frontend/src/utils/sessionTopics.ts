import type { DailySession } from '../services/dailySession'

// Temas del paso 2 de la sesión de hoy (nuevos y añadidos), en orden
export function sessionTopicIds(session: DailySession): number[] {
  return [...session.new_topics, ...session.extra_topics].map((t) => t.topic_id)
}
