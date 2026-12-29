import { apiFetch } from './api'

export type DayType =
  | 'nuevo'
  | 'repaso'
  | 'simulacro_bloque'
  | 'repaso_bloque'
  | 'simulacro_parcial'
  | 'repaso_fallos'
  | 'caso_practico'
  | 'descanso'
  | 'festivo'
  | 'examen'

export type PatternType = 'nuevo' | 'repaso' | 'descanso'
export type DayStatus = 'done' | 'pending' | 'missed' | 'upcoming' | 'rest' | 'exam' | 'skipped'
export type Comfort = 'auto' | 'comodo' | 'normal' | 'dificil'

export interface StudyPlanSettings {
  weekly_pattern: Record<string, PatternType>
  taper_days: number
  sim_min: number
  sim_max: number | null
  national_holidays: boolean
  case_practice_per_week: number
  start_from_scratch: boolean
  consolidation_share: number
}

export interface BlockPace {
  block_id: number | null
  block: string | null
  comfort: Comfort
  effective_comfort: Exclude<Comfort, 'auto'>
  topics_per_day: number
  manual_pace: number | null
  source: 'manual' | 'usuario' | 'tests' | 'auto'
  accuracy: number | null
  pending: number
  total: number
  adjusted: boolean
}

export interface PlanException {
  date: string
  type: 'festivo' | 'descanso'
  reason: string | null
}

export interface TargetExam {
  exam_id: number
  name: string
  exam_date: string
  test_question_count: number | null
}

export interface StudyPlan {
  id: number
  start_date: string
  exam_date: string | null
  exam: TargetExam | null
  settings: StudyPlanSettings
  last_regenerated_at: string | null
  last_reason: string | null
  paces: BlockPace[]
  exceptions: PlanException[]
  summary: {
    topics_total: number
    topics_covered: number
    topics_pending: number
    topics_unscheduled: number
    expected_by_today: number
    covered_by_today: number
    delta: number
    study_days_total: number
    study_days_past: number
    study_days_done: number
    temario_end_date: string | null
    days_to_exam: number | null
  }
  // Ritmo real de las últimas 4 semanas frente al previsto
  pace: {
    status: 'unknown' | 'ok' | 'tight' | 'behind'
    planned: number
    studied: number
    compliance: number | null
    projected_end_date: string | null
    topics_left_at_exam: number | null
  }
  warnings: string[]
}

export interface PlanState {
  today: string
  target_exam: TargetExam | null
  plan: StudyPlan | null
}

export interface PlanDayTopic {
  topic_id: number
  number: number
  title: string
  block_id: number | null
  block: string | null
  role: 'nuevo' | 'repaso'
  studied: boolean
}

// Algo que hacer un día: un día puede juntar varias (temas nuevos, un simulacro de bloque, un caso práctico…)
export interface DayActivity {
  type: DayType
  label: string
  blocks: { block_id: number; name: string | null }[]
  question_count: number | null
  done: boolean
  // null: no lleva test o lo cubre el que mezcla los temas del día
  test: DayTest | null
}

export interface DayTest {
  params: { mode: string; question_count: number; topic_ids: number[]; block_ids: number[] }
  test_attempt_id: number | null
  test_url: string | null
}

export interface PlanDay {
  date: string
  weekday: string
  // Tipo principal; types los trae todos. Solo descanso, festivo y examen van siempre solos
  type: DayType
  types: DayType[]
  label: string
  phase: 'temario' | 'consolidacion' | 'taper'
  is_today: boolean
  is_locked: boolean
  status: DayStatus
  status_source: 'manual' | 'auto'
  holiday: string | null
  topics: PlanDayTopic[]
  blocks: { block_id: number; name: string | null }[]
  // La primera es la del tipo principal. Vacío en los días de descanso y en el examen
  activities: DayActivity[]
  question_count: number | null
  checklist: { key: string; type: DayType; label: string; done: boolean }[]
  test: DayTest | null
  note: string | null
  app_url: string
}

export interface CalendarResponse {
  today: string
  plan: StudyPlan
  days: PlanDay[]
}

export interface DayChanges {
  status?: 'done' | 'pending' | 'skipped' | 'auto'
  checklist?: Record<string, boolean>
  note?: string
  reset?: boolean
  // Todos los tipos del día
  types?: DayType[]
  blocks?: Partial<Record<'repaso_bloque' | 'simulacro_bloque', number[]>>
  question_counts?: Partial<Record<DayType, number>>
  add_topic_ids?: number[]
  // Un día puede tener temas nuevos y de repaso; si el tema ya está, cambia de papel
  add_new_topic_ids?: number[]
  add_review_topic_ids?: number[]
  remove_topic_ids?: number[]
  move_topic_ids?: number[]
  move_to?: string
  question_count?: number
}

export interface CreatePlanPayload {
  start_date?: string
  start_from_scratch?: boolean
  settings?: Partial<StudyPlanSettings>
}

export function fetchPlanState(): Promise<PlanState> {
  return apiFetch<PlanState>('/study-plan')
}

export function fetchCalendar(from: string, to: string): Promise<CalendarResponse> {
  return apiFetch<CalendarResponse>(`/study-plan/calendar?from=${from}&to=${to}`)
}

export function createPlan(payload: CreatePlanPayload): Promise<PlanState> {
  return apiFetch<PlanState>('/study-plan', { method: 'POST', body: JSON.stringify(payload) })
}

export function updatePlanSettings(payload: { start_date?: string; settings?: Partial<StudyPlanSettings> }): Promise<PlanState> {
  return apiFetch<PlanState>('/study-plan/settings', { method: 'PUT', body: JSON.stringify(payload) })
}

export function regeneratePlan(reason?: string): Promise<PlanState> {
  return apiFetch<PlanState>('/study-plan/regenerate', { method: 'POST', body: JSON.stringify({ reason }) })
}

export function setBlockPace(blockId: number, payload: { comfort?: Comfort; topics_per_day?: number | null }): Promise<PlanState> {
  return apiFetch<PlanState>(`/study-plan/paces/${blockId}`, { method: 'PUT', body: JSON.stringify(payload) })
}

export function addPlanException(payload: { date: string; until?: string; type: 'festivo' | 'descanso'; reason?: string }): Promise<unknown> {
  return apiFetch('/study-plan/exceptions', { method: 'POST', body: JSON.stringify(payload) })
}

export function removePlanException(date: string): Promise<unknown> {
  return apiFetch(`/study-plan/exceptions/${date}`, { method: 'DELETE' })
}

export function deletePlan(): Promise<unknown> {
  return apiFetch('/study-plan', { method: 'DELETE' })
}

export function updatePlanDay(date: string, changes: DayChanges): Promise<PlanDay> {
  return apiFetch<PlanDay>(`/study-plan/days/${date}`, { method: 'PUT', body: JSON.stringify(changes) })
}

export function createDayTest(date: string, type: DayType): Promise<{ test_id: number; app_url: string }> {
  return apiFetch<{ test_id: number; app_url: string }>(`/study-plan/days/${date}/test`, { method: 'POST', body: JSON.stringify({ type }) })
}
