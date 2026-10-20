import type { Exam, ExamFormat } from '../types'

// Formato del examen + configuración del ejercicio tipo test (helpers compartidos)

export interface ExamFormatValue {
  exam_format: ExamFormat
  test_question_count: string
  test_options_count: string
  test_penalty: string
  test_duration_minutes: string
}

export const FORMAT_OPTIONS: { value: ExamFormat; label: string; icon: string; description: string }[] = [
  { value: 'desarrollo', label: 'Desarrollo', icon: 'edit_note', description: 'Se sortean temas y desarrollas algunos' },
  { value: 'test',       label: 'Tipo test',  icon: 'checklist', description: 'Preguntas con varias respuestas' },
  { value: 'ambos',      label: 'Ambos',      icon: 'library_books', description: 'Un ejercicio test y otro de desarrollo' },
]

// Penalización: fracción de acierto que resta cada fallo
export const PENALTY_OPTIONS = [
  { value: '0',      label: 'No resta' },
  { value: '0.5',    label: '1/2' },
  { value: '0.3333', label: '1/3' },
  { value: '0.25',   label: '1/4' },
]

export function toNumber(value: number | string | null | undefined): number | null {
  if (value === null || value === undefined || value === '') return null
  const n = Number(value)
  return Number.isFinite(n) ? n : null
}

export function hasTest(format: ExamFormat | null | undefined): boolean {
  return format === 'test' || format === 'ambos'
}

export function hasDevelopment(format: ExamFormat | null | undefined): boolean {
  return (format ?? 'desarrollo') !== 'test'
}

export function penaltyLabel(penalty: number | string | null | undefined): string {
  const n = toNumber(penalty) ?? 0
  const match = PENALTY_OPTIONS.find((o) => Math.abs(Number(o.value) - n) < 0.001)
  if (match) return n === 0 ? 'sin penalización' : `cada fallo resta ${match.label}`
  return `cada fallo resta ${n.toFixed(2)}`
}

export function examFormatValueFrom(exam: Exam | null | undefined): ExamFormatValue {
  const penalty = toNumber(exam?.test_penalty)
  return {
    exam_format: exam?.exam_format ?? 'desarrollo',
    test_question_count: toNumber(exam?.test_question_count)?.toString() ?? '',
    test_options_count: toNumber(exam?.test_options_count)?.toString() ?? '4',
    test_penalty: penalty === null
      ? '0.3333'
      : PENALTY_OPTIONS.find((o) => Math.abs(Number(o.value) - penalty) < 0.001)?.value ?? String(penalty),
    test_duration_minutes: toNumber(exam?.test_duration_minutes)?.toString() ?? '',
  }
}

// Payload para la API. Si el examen no tiene test, se limpian sus campos.
export function examFormatPayload(value: ExamFormatValue) {
  const withTest = hasTest(value.exam_format)
  const int = (v: string) => (withTest && v !== '' ? parseInt(v, 10) : null)
  return {
    exam_format: value.exam_format,
    test_question_count: int(value.test_question_count),
    test_options_count: int(value.test_options_count),
    test_penalty: withTest ? Number(value.test_penalty) : null,
    test_duration_minutes: int(value.test_duration_minutes),
  }
}
