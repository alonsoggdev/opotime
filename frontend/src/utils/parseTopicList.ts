export interface ParsedTopic {
  title: string
  topic_number: number
  // Bloque detectado a partir de la cabecera que precede al tema
  category?: string
}

export type ParseResult =
  | { ok: true; topics: ParsedTopic[] }
  | { ok: false; error: string }

// Inicio de tema numerado, con o sin viñeta/espacios delante.
// Cubre: "- Tema 1. ", "Tema 3. ", "1. ", "- - Tema 91. ", "1) ", "1: ", etc.
const TOPIC_START_RE = /^[-•*·▪▸\s]*(?:tema\s+)?(\d+)[\s.):—–\-]+\s*/i

// Viñeta pura sin numeración: "- Título", "• Título"
const PURE_BULLET_RE = /^[-•*·▪▸]\s+/

// Cabeceras explícitas de bloque: "Bloque I", "Parte 2", "Módulo A", "Título III", "Grupo B"...
const EXPLICIT_BLOCK_RE = /^(?:bloque|parte|m[oó]dulo|grupo|secci[oó]n|t[ií]tulo|materia)\b/i

// Longitud máxima del nombre de bloque que admite el backend
const MAX_BLOCK_LENGTH = 100

// Una línea no numerada justo antes de un tema es cabecera de bloque si lo dice
// explícitamente ("Bloque I") o si es corta y no acaba en punto: las líneas de
// continuación de un tema partido (PDF) suelen terminar en "." o ",".
function isBlockHeader(line: string, next: string | undefined, isTopic: (l: string) => boolean): boolean {
  if (!next || !isTopic(next) || isTopic(line)) return false
  if (EXPLICIT_BLOCK_RE.test(line)) return true
  return line.length <= 150 && !/[.,;:]$/.test(line)
}

// Limpia la cabecera: quita viñetas y rangos tipo "(temas 1–6)"
function cleanBlockName(line: string): string {
  return line
    .replace(PURE_BULLET_RE, '')
    .replace(/\s*\(\s*temas?\s+\d+\s*[-–—]\s*\d+\s*\)\s*$/i, '')
    .replace(/[:\s]+$/, '')
    .trim()
    .slice(0, MAX_BLOCK_LENGTH)
}

// Recorre las líneas asignando a cada tema el bloque de la última cabecera vista
function collectTopics(
  lines: string[],
  isTopic: (l: string) => boolean,
  toTopic: (line: string, index: number) => ParsedTopic,
): ParsedTopic[] {
  const topics: ParsedTopic[] = []
  let block: string | undefined

  lines.forEach((line, i) => {
    if (isTopic(line)) {
      const topic = toTopic(line, topics.length)
      topics.push(block ? { ...topic, category: block } : topic)
    } else if (isBlockHeader(line, lines[i + 1], isTopic)) {
      block = cleanBlockName(line) || undefined
    }
  })

  return topics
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

  // Intento 1: líneas numeradas (con o sin viñeta delante).
  // Las líneas de continuación de PDF no empiezan con número+separador, así que no cuelan.
  const isNumbered = (l: string) => TOPIC_START_RE.test(l)
  if (lines.filter(isNumbered).length >= 2) {
    const topics = collectTopics(lines, isNumbered, (line) => {
      const numMatch = line.match(/^[-•*·▪▸\s]*(?:tema\s+)?(\d+)/i)
      const topicNumber = numMatch ? parseInt(numMatch[1], 10) : 0
      const title = line.replace(TOPIC_START_RE, '').trim()
      return { title, topic_number: topicNumber }
    }).filter((t) => t.title.length > 3)

    if (topics.length >= 2) {
      return { ok: true, topics }
    }
  }

  // Intento 2: viñetas puras sin numeración (asigna números automáticamente).
  const isBullet = (l: string) => PURE_BULLET_RE.test(l) && !TOPIC_START_RE.test(l)
  const bulletCount = lines.filter(isBullet).length
  if (bulletCount >= 2 && bulletCount >= lines.length * 0.5) {
    const topics = collectTopics(lines, isBullet, (line, i) => ({
      title: line.replace(PURE_BULLET_RE, '').trim(),
      topic_number: i + 1,
    })).filter((t) => t.title.length > 0)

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
