export interface ParsedTopic {
  title: string
  topic_number: number
}

export type ParseResult =
  | { ok: true; topics: ParsedTopic[] }
  | { ok: false; error: string }

// Inicio de tema numerado, con o sin viñeta/espacios delante.
// Cubre: "- Tema 1. ", "Tema 3. ", "1. ", "- - Tema 91. ", "1) ", "1: ", etc.
const TOPIC_START_RE = /^[-•*·▪▸\s]*(?:tema\s+)?(\d+)[\s.):—–\-]+\s*/i

// Viñeta pura sin numeración: "- Título", "• Título"
const PURE_BULLET_RE = /^[-•*·▪▸]\s+/

export function parseTopicList(text: string): ParseResult {
  const lines = text
    .split('\n')
    .map((l) => l.trim())
    .filter(Boolean)

  if (lines.length < 2) {
    return {
      ok: false,
      error: 'El texto es demasiado corto. Necesitas al menos 2 temas.',
    }
  }

  // Intento 1: líneas numeradas (con o sin viñeta delante).
  // Las líneas de continuación de PDF no empiezan con número+separador, así que no cuelan.
  const numberedLines = lines.filter((l) => TOPIC_START_RE.test(l))
  if (numberedLines.length >= 2) {
    const topics = numberedLines
      .map((line) => {
        const numMatch = line.match(/^[-•*·▪▸\s]*(?:tema\s+)?(\d+)/i)
        const topicNumber = numMatch ? parseInt(numMatch[1], 10) : 0
        const title = line.replace(TOPIC_START_RE, '').trim()
        return { title, topic_number: topicNumber }
      })
      .filter((t) => t.title.length > 3)

    if (topics.length >= 2) {
      return { ok: true, topics }
    }
  }

  // Intento 2: viñetas puras sin numeración (asigna números automáticamente).
  const bulletLines = lines.filter(
    (l) => PURE_BULLET_RE.test(l) && !TOPIC_START_RE.test(l),
  )
  if (bulletLines.length >= 2 && bulletLines.length >= lines.length * 0.5) {
    const topics = bulletLines
      .map((line, i) => ({
        title: line.replace(PURE_BULLET_RE, '').trim(),
        topic_number: i + 1,
      }))
      .filter((t) => t.title.length > 0)

    if (topics.length >= 2) {
      return { ok: true, topics }
    }
  }

  return {
    ok: false,
    error:
      'No se encontró un formato reconocible. Usa numeración (1. 2. 3.) o viñetas (- • *) para separar los temas, o añádelos uno a uno.',
  }
}
