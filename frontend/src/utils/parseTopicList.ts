export interface ParsedTopic {
  title: string
  topic_number: number
}

export type ParseResult =
  | { ok: true; topics: ParsedTopic[] }
  | { ok: false; error: string }

// Numeraciones: "1. ", "1) ", "1: ", "Tema 1. ", "TEMA 1 - ", "1 - "
const NUMBERED_RE = /^(?:tema\s+)?(\d+)[\s.):—–-]+\s*/i

// Viñetas: "- ", "• ", "* ", "· ", "▪ ", "▸ "
const BULLET_RE = /^[-•*·▪▸]\s+/

function extractNumbered(lines: string[]): ParsedTopic[] | null {
  const matching = lines.filter((l) => NUMBERED_RE.test(l))

  // Exigimos que al menos la mitad de las líneas coincidan
  if (matching.length < 2 || matching.length < lines.length * 0.5) {
    return null
  }

  return matching.map((line) => {
    const numMatch = line.match(/^(?:tema\s+)?(\d+)/i)
    const topicNumber = numMatch ? parseInt(numMatch[1], 10) : 0
    const title = line.replace(NUMBERED_RE, '').trim()
    return { title, topic_number: topicNumber }
  }).filter((t) => t.title.length > 0)
}

function extractBullets(lines: string[]): ParsedTopic[] | null {
  const matching = lines.filter((l) => BULLET_RE.test(l))

  if (matching.length < 2 || matching.length < lines.length * 0.5) {
    return null
  }

  return matching.map((line, i) => ({
    title: line.replace(BULLET_RE, '').trim(),
    topic_number: i + 1,
  })).filter((t) => t.title.length > 0)
}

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

  const byNumber = extractNumbered(lines)
  if (byNumber && byNumber.length >= 2) {
    return { ok: true, topics: byNumber }
  }

  const byBullet = extractBullets(lines)
  if (byBullet && byBullet.length >= 2) {
    return { ok: true, topics: byBullet }
  }

  return {
    ok: false,
    error:
      'No se encontró un formato reconocible. Usa numeración (1. 2. 3.) o viñetas (- • *) para separar los temas, o añádelos uno a uno.',
  }
}
