import type { Exam, ExamStatus, ExamType, LanguageSkill, TestBlockGroup, UserTopic } from '../types'

// Tipo de prueba + configuración del ejercicio tipo test (helpers compartidos)

// Grupo del reparto por bloques mientras se edita (count como texto del input)
export interface BlockGroupDraft {
  key: string
  category_ids: number[]
  count: string
}

export interface ExamFormatValue {
  type: ExamType
  test_question_count: string
  test_options_count: string
  test_penalty: string
  test_duration_minutes: string
  // Vacío = sin reparto: las preguntas salen de todo el temario
  distribution: BlockGroupDraft[]
}

export const TYPE_OPTIONS: { value: ExamType; label: string; icon: string; description: string }[] = [
  { value: 'test',          label: 'Tipo test',     icon: 'checklist',     description: 'Preguntas con varias respuestas' },
  { value: 'desarrollo',    label: 'Desarrollo',    icon: 'edit_note',     description: 'Se sortean temas y desarrollas algunos' },
  { value: 'mixto',         label: 'Mixta',         icon: 'library_books', description: 'Un mismo ejercicio con parte test y parte de desarrollo' },
  { value: 'caso_practico', label: 'Caso práctico', icon: 'cases',         description: 'Resolver supuestos aplicando el temario' },
  { value: 'idiomas',       label: 'Idioma',        icon: 'translate',     description: 'Prueba de nivel de un idioma' },
]

export function typeLabel(type: ExamType): string {
  return TYPE_OPTIONS.find((o) => o.value === type)?.label ?? type
}

export function typeIcon(type: ExamType): string {
  return TYPE_OPTIONS.find((o) => o.value === type)?.icon ?? 'assignment'
}

export const LANGUAGE_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2']

export const LANGUAGE_SKILL_OPTIONS: { value: LanguageSkill; label: string }[] = [
  { value: 'reading',   label: 'Comprensión lectora' },
  { value: 'listening', label: 'Comprensión oral' },
  { value: 'writing',   label: 'Expresión escrita' },
  { value: 'speaking',  label: 'Expresión oral' },
  { value: 'grammar',   label: 'Gramática' },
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

export function hasTest(type: ExamType | null | undefined): boolean {
  return type === 'test' || type === 'mixto'
}

export function hasDevelopment(type: ExamType | null | undefined): boolean {
  return type === 'desarrollo' || type === 'mixto'
}

// Próxima prueba pendiente con fecha (la más cercana); si ninguna tiene fecha, la primera pendiente
export function nextExam(exams: Exam[]): Exam | null {
  const today = new Date().toISOString().slice(0, 10)
  const pending = exams.filter((e) => e.status === 'pending')
  const dated = pending
    .filter((e) => e.exam_date && e.exam_date >= today)
    .sort((a, b) => (a.exam_date as string).localeCompare(b.exam_date as string))
  return dated[0] ?? pending[0] ?? null
}

export function penaltyLabel(penalty: number | string | null | undefined): string {
  const n = toNumber(penalty) ?? 0
  const match = PENALTY_OPTIONS.find((o) => Math.abs(Number(o.value) - n) < 0.001)
  if (match) return n === 0 ? 'sin penalización' : `cada fallo resta ${match.label}`
  return `cada fallo resta ${n.toFixed(2)}`
}

export function parseDistribution(raw: string | null | undefined): TestBlockGroup[] {
  if (!raw) return []
  try {
    const parsed = JSON.parse(raw)
    return Array.isArray(parsed)
      ? parsed.map((g) => ({ category_ids: (g.category_ids ?? []).map(Number), count: Number(g.count) || 0 }))
      : []
  } catch {
    return []
  }
}

// Bloques usados por los temas del usuario, ordenados por nombre
export function blocksFromTopics(topics: UserTopic[]): { id: number; name: string }[] {
  const map = new Map<number, string>()
  topics.forEach((t) => { if (t.category_id && t.category) map.set(Number(t.category_id), t.category) })
  return [...map.entries()].map(([id, name]) => ({ id, name })).sort((a, b) => a.name.localeCompare(b.name))
}

export function draftKey(): string {
  return Math.random().toString(36).slice(2)
}

export function distributionTotal(groups: { count: string | number }[]): number {
  return groups.reduce((sum, g) => sum + (parseInt(String(g.count), 10) || 0), 0)
}

export function examFormatValueFrom(exam: Exam | null | undefined): ExamFormatValue {
  const penalty = toNumber(exam?.test_penalty)
  return {
    type: exam?.type ?? 'desarrollo',
    test_question_count: toNumber(exam?.test_question_count)?.toString() ?? '',
    test_options_count: toNumber(exam?.test_options_count)?.toString() ?? '4',
    test_penalty: penalty === null
      ? '0.3333'
      : PENALTY_OPTIONS.find((o) => Math.abs(Number(o.value) - penalty) < 0.001)?.value ?? String(penalty),
    test_duration_minutes: toNumber(exam?.test_duration_minutes)?.toString() ?? '',
    distribution: parseDistribution(exam?.test_block_distribution).map((g) => ({
      key: draftKey(),
      category_ids: g.category_ids,
      count: String(g.count),
    })),
  }
}

// Payload para la API. Si la prueba no tiene test, se limpian sus campos.
// Con reparto por bloques, el nº de preguntas es la suma de los grupos.
export function examFormatPayload(value: ExamFormatValue) {
  const withTest = hasTest(value.type)
  const int = (v: string) => (withTest && v !== '' ? parseInt(v, 10) : null)
  const groups = withTest
    ? value.distribution
        .filter((g) => g.category_ids.length > 0 && parseInt(g.count, 10) > 0)
        .map((g) => ({ category_ids: g.category_ids, count: parseInt(g.count, 10) }))
    : []
  return {
    type: value.type,
    test_question_count: groups.length > 0 ? distributionTotal(groups) : int(value.test_question_count),
    test_block_distribution: groups.length > 0 ? groups : null,
    test_options_count: int(value.test_options_count),
    test_penalty: withTest ? Number(value.test_penalty) : null,
    test_duration_minutes: int(value.test_duration_minutes),
  }
}

export const STATUS_OPTIONS: { value: ExamStatus; label: string; cls: string }[] = [
  { value: 'pending', label: 'Pendiente',   cls: 'bg-surface-container-high text-on-surface-variant' },
  { value: 'done',    label: 'Realizada',   cls: 'bg-tertiary-fixed text-on-tertiary-fixed' },
  { value: 'passed',  label: 'Superada',    cls: 'bg-secondary-container text-on-secondary-container' },
  { value: 'failed',  label: 'No superada', cls: 'bg-error-container text-on-error-container' },
]

// Días que faltan hasta una fecha YYYY-MM-DD (negativo si ya pasó)
export function daysUntil(date: string): number {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const target = new Date(`${date}T00:00:00`)
  return Math.round((target.getTime() - today.getTime()) / 86_400_000)
}

// "2 h 15 min", "45 min"
export function formatMinutes(minutes: number): string {
  const h = Math.floor(minutes / 60)
  const m = minutes % 60
  if (h === 0) return `${m} min`
  return m === 0 ? `${h} h` : `${h} h ${m} min`
}
