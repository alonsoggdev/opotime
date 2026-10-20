// Parser de preguntas tipo test pegadas como texto (desde un PDF, Word, web...).
//
// Formato admitido:
//
//   1. ¿Enunciado de la pregunta?        ← numerada ("1." "1)" "Pregunta 1:") o, si no hay
//   a) Primera respuesta                    numeración, separadas por una línea en blanco
//   b) Respuesta correcta *              ← "*" al principio o al final marca la correcta
//   c) Otra respuesta
//   Respuesta: b                         ← alternativa al "*": "Respuesta/Solución/Correcta: b, c"
//   Explicación: texto opcional
//
// Varias respuestas correctas: varios "*" o "Respuesta: a, c" (también "a y c").

export interface ParsedQuestion {
  statement: string
  explanation: string | null
  options: { text: string; is_correct: boolean }[]
}

export interface ParseQuestionError {
  number: number
  preview: string
  message: string
}

export interface ParseQuestionsResult {
  questions: ParsedQuestion[]
  errors: ParseQuestionError[]
}

const QUESTION_START_RE = /^(?:pregunta\s*)?(\d+)\s*[.):-]\s*(.*)$/i
const OPTION_RE = /^(\*?)\s*([a-j])\s*[).:-]\s+(.+)$/i
const ANSWER_RE = /^(?:respuestas?(?:\s+correctas?)?|soluci[oó]n(?:es)?|correctas?|sol)\s*[:=]\s*(.+)$/i
const EXPLANATION_RE = /^(?:explicaci[oó]n|justificaci[oó]n|nota)\s*[:=]\s*(.*)$/i
const TRAILING_MARK_RE = /\s*(?:\*|\(correcta\)|✓|✔)\s*$/i

interface Draft {
  statement: string[]
  options: { letter: string; text: string; correct: boolean }[]
  answerLetters: string[] | null
  explanation: string[] | null
}

function emptyDraft(): Draft {
  return { statement: [], options: [], answerLetters: null, explanation: null }
}

function isEmptyDraft(d: Draft): boolean {
  return d.statement.length === 0 && d.options.length === 0
}

export function parseQuestionList(text: string): ParseQuestionsResult {
  const lines = text.replace(/\r\n?/g, '\n').split('\n').map((l) => l.trim())

  // Si hay líneas numeradas seguidas de opciones, la numeración marca el inicio de cada pregunta.
  // Si no, cada bloque separado por línea en blanco es una pregunta.
  const numbered = lines.some((l, i) => QUESTION_START_RE.test(l) && lines.slice(i + 1, i + 6).some((n) => OPTION_RE.test(n)))

  const drafts: Draft[] = []
  let current = emptyDraft()
  // Último campo al que se añaden las líneas de continuación
  let target: 'statement' | 'option' | 'explanation' = 'statement'

  function flush() {
    if (!isEmptyDraft(current)) drafts.push(current)
    current = emptyDraft()
    target = 'statement'
  }

  for (const line of lines) {
    if (line === '') {
      if (!numbered) flush()
      continue
    }

    const questionStart = numbered ? line.match(QUESTION_START_RE) : null
    if (questionStart) {
      flush()
      if (questionStart[2]) current.statement.push(questionStart[2])
      continue
    }

    const answer = line.match(ANSWER_RE)
    if (answer) {
      current.answerLetters = answer[1].toLowerCase().match(/\b[a-j]\b/g) ?? []
      continue
    }

    const explanation = line.match(EXPLANATION_RE)
    if (explanation) {
      current.explanation = explanation[1] ? [explanation[1]] : []
      target = 'explanation'
      continue
    }

    const option = line.match(OPTION_RE)
    // Una línea tipo "a) ..." solo es opción si ya hay enunciado
    if (option && current.statement.length > 0) {
      const raw = option[3]
      const trailing = TRAILING_MARK_RE.test(raw)
      current.options.push({
        letter: option[2].toLowerCase(),
        text: raw.replace(TRAILING_MARK_RE, '').trim(),
        correct: option[1] === '*' || trailing,
      })
      target = 'option'
      continue
    }

    // Línea de continuación
    if (target === 'explanation' && current.explanation) {
      current.explanation.push(line)
    } else if (target === 'option' && current.options.length > 0) {
      current.options[current.options.length - 1].text += ' ' + line
    } else {
      current.statement.push(line)
    }
  }
  flush()

  const questions: ParsedQuestion[] = []
  const errors: ParseQuestionError[] = []

  drafts.forEach((d, i) => {
    const statement = d.statement.join(' ').replace(/\s+/g, ' ').trim()
    const options = d.options.map((o) => ({
      text: o.text.replace(/\s+/g, ' ').trim(),
      is_correct: d.answerLetters ? d.answerLetters.includes(o.letter) : o.correct,
    }))
    const preview = statement.length > 60 ? statement.slice(0, 60) + '…' : statement

    let message: string | null = null
    if (!statement) message = 'Falta el enunciado'
    else if (options.length < 2) message = 'Necesita al menos 2 respuestas (a), b)…)'
    else if (!options.some((o) => o.is_correct)) message = 'No se ha marcado ninguna respuesta correcta'

    if (message) {
      errors.push({ number: i + 1, preview: preview || '(vacía)', message })
    } else {
      questions.push({
        statement,
        explanation: d.explanation && d.explanation.join(' ').trim() ? d.explanation.join(' ').trim() : null,
        options,
      })
    }
  })

  return { questions, errors }
}
