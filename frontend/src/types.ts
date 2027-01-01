export type AccessSource = 'admin' | 'subscription' | 'trial' | 'vip' | 'none'

export interface AccessState {
  has_access: boolean
  source: AccessSource
  trial_ends_at: string | null
  subscription: Subscription | null
}

export interface Subscription {
  id: number
  user_id: number
  plan_id: number
  start_date: string
  end_date: string | null
  status: 'active' | 'canceled' | 'expired'
  plan_name?: string
  billing_cycle?: string
  price?: string | number
}

export interface User {
  id: number
  email: string
  role_id: number
  role_name?: 'admin' | 'user' | 'vip'
  oposicion_id: number | null
  provider: string
  provider_id: string | null
  created_at: string
  password?: string
}

export interface Oposicion {
  id: number
  name: string
  user_count: number
  created_at: string
  updated_at: string
}

export interface AuthSession {
  token: string
  user: User
  access: AccessState
}

export interface TopicCategory {
  id: number
  name: string
  created_at: string
  updated_at: string
}

export type TopicImportance = 1 | 2 | 3

export interface UserTopic {
  // user_topics columns
  id: number
  user_id: number
  topic_id: number
  // Prueba dueña del tema (temario propio de esa prueba)
  exam_id: number | string | null
  status: 'not_started' | 'in_progress' | 'mastered'
  // importancia opcional: 1 baja, 2 media, 3 alta (llega como string desde la API)
  importance: TopicImportance | `${TopicImportance}` | null
  study_count: number
  last_studied_at: string | null
  next_review_at: string | null
  ease_factor: string
  interval_days: number
  created_at: string
  updated_at: string
  // joined from topics
  title: string
  description: string | null
  topic_number: number
  category: string | null
  category_id: number | null
  mock_exam_count: number
  // nota 0–10 del repaso de hoy (la API puede enviarla como texto; null si no se ha repasado hoy)
  today_score: number | null
  // origen del repaso de hoy (null si no se ha repasado hoy)
  today_source: 'self' | 'academia' | null
}

export interface TopicsResponse {
  topics: UserTopic[]
  total: number
}

export interface StudySession {
  id: number
  user_id: number
  // null: la sesión de hoy completa o una sesión libre
  topic_id: number | null
  pomodoro_enabled: number
  started_at: string
  ended_at: string | null
  duration_minutes: number | null
  notes: string | null
  created_at: string
}

export interface TopicReview {
  id: number
  user_id: number
  topic_id: number
  reviewed_at: string
  performance_score: number
  source: 'self' | 'academia' | 'test'
  new_interval_days: number
  new_ease_factor: string
  created_at: string
}

export interface UserPreferences {
  pomodoro_enabled?: string
  daily_topics_goal?: string
  // Minutos de estudio por día de la semana: JSON { "1": 120, … "7": 0 } (1 = lunes)
  study_minutes?: string
  study_by_blocks?: string  // '1' = sí, '0' = no
  email_daily_digest?: string  // '0' = desactivado (activado por defecto si no existe)
  initial_progress_done?: string
  [key: string]: string | undefined
}

// Tipo de prueba de un proceso de oposición. mixto = un ejercicio con parte test y parte desarrollo
export type ExamType = 'test' | 'desarrollo' | 'mixto' | 'caso_practico' | 'idiomas'

// Estado de la prueba real: pendiente, realizada (sin nota aún), superada o no superada
export type ExamStatus = 'pending' | 'done' | 'passed' | 'failed'

export interface CasePracticeConfig {
  cases_count: number | null
  cases_to_choose: number | null
  duration_minutes: number | null
}

export type LanguageSkill = 'reading' | 'listening' | 'writing' | 'speaking' | 'grammar'

export interface LanguageConfig {
  language: string
  level: string | null
  skills: LanguageSkill[]
  duration_minutes: number | null
}

// Temario que una prueba toma de otra: entera (category_id null) o solo un bloque
export interface ExamInclude {
  exam_id: number
  category_id: number | null
}

// Caso práctico resuelto o sesión de idioma
export interface PracticeSession {
  id: number | string
  exam_id: number | string
  kind: 'caso_practico' | 'idiomas'
  title: string | null
  skill: LanguageSkill | null
  duration_minutes: number | string | null
  score: number | string | null
  notes: string | null
  practiced_at: string
  topics: { topic_id: number | string; score: number | string; title: string; topic_number: number | string }[]
}

export interface PracticeStats {
  count: number
  minutes: number
  minutes_week: number
  minutes_by_skill: Partial<Record<LanguageSkill, number>> | []
  avg_score: number | null
}

export interface Process {
  id: number | string
  user_id: number | string
  oposicion_id: number | string | null
  name: string
  is_active: number | string
  finished_at: string | null
  created_at: string
  updated_at: string
}

// Prueba de un proceso (tabla exams)
export interface Exam {
  id: number
  process_id: number
  name: string
  type: ExamType
  position: number
  is_eliminatory: boolean
  description: string | null
  exam_date: string | null
  // Sorteo de temas (desarrollo y mixto)
  topics_per_draw: number | string | null
  topics_to_develop: number | string | null
  // Configuración del ejercicio tipo test (la API devuelve los numéricos como string)
  test_question_count: number | string | null
  test_options_count: number | string | null
  test_penalty: number | string | null  // fracción de acierto que resta cada fallo
  test_duration_minutes: number | string | null
  // Reparto de preguntas por bloques (JSON de TestBlockGroup[]) o null
  test_block_distribution: string | null
  // Configuración propia de caso práctico / idiomas
  config: CasePracticeConfig | LanguageConfig | null
  status: ExamStatus
  result_score: number | string | null
  includes: ExamInclude[]
  own_topic_count: number
  // Temas propios + los de las pruebas (o bloques) que incluye
  effective_topic_ids: number[]
  // Sesiones de práctica registradas (casos prácticos e idiomas)
  practice_count: number
  practice_minutes: number
  is_active: number
  created_at: string
  updated_at: string
}

export interface MockExamDrawnTopic {
  id: number
  mock_exam_id: number
  topic_id: number
  was_developed: number
  performance_score: number | null
  created_at: string
  title: string
  topic_number: number
  category: string | null
}

export interface Faq {
  id: number
  question: string
  answer: string
  display_order: number
}

export interface MockExam {
  id: number
  user_id: number
  exam_id: number | null
  topics_per_draw: number
  topics_to_develop: number
  duration_minutes: number
  status: 'pending' | 'in_progress' | 'completed'
  started_at: string | null
  completed_at: string | null
  created_at: string
  updated_at: string
  drawn_topics: MockExamDrawnTopic[]
}

// ─── Banco de preguntas y simulacros tipo test ───────────────────────────────

export interface QuestionOption {
  id: number
  question_id: number
  text: string
  position: number
  // Ausente mientras el test está en curso
  is_correct?: number | string
}

export interface Question {
  id: number
  user_id: number
  exam_id: number | string | null
  statement: string
  explanation: string | null
  topic_id: number | null
  category_id: number | null
  created_at: string
  updated_at: string
  topic_title: string | null
  topic_number: number | null
  category_name: string | null
  times_answered: number | string
  times_correct: number | string
  options: QuestionOption[]
}

// Grupo del reparto por bloques: `count` preguntas al azar entre los bloques del grupo
export interface TestBlockGroup {
  category_ids: number[]
  count: number
}

// 'daily' = repaso mixto de la sesión de hoy; 'custom' = preguntas elegidas por el asistente de IA (solo los crea el servidor)
export type TestMode = 'full' | 'topics' | 'failed' | 'review' | 'exam' | 'daily' | 'custom'
export type AnswerResult = 'correct' | 'wrong' | 'blank'

export interface TestAttempt {
  id: number
  user_id: number
  // Prueba tipo test a la que pertenece (null en tests anteriores a los procesos)
  exam_id: number | string | null
  mode: TestMode
  // Nombre que le ha puesto el asistente de IA (null = el de su modo)
  title: string | null
  question_count: number
  duration_minutes: number | null
  penalty: string
  status: 'in_progress' | 'completed'
  correct_count: number | null
  wrong_count: number | null
  blank_count: number | null
  score: string | null
  started_at: string | null
  completed_at: string | null
  created_at: string
  updated_at: string
}

export interface TestQuestion {
  test_attempt_id: number
  question_id: number
  position: number
  statement: string | null
  explanation?: string | null
  topic_id: number | null
  category_id: number | null
  topic_title: string | null
  topic_number: number | null
  options: QuestionOption[]
  // Varias respuestas correctas (se muestran casillas en vez de radio)
  is_multiple: boolean
  selected_option_ids: number[]
  // Opciones marcadas como posibles (dudas) además de la contestada
  possible_option_ids: number[]
  result: AnswerResult | null
  // La pregunta ya está en los apuntes de su tema (tarjeta en «Mis fallos»)
  in_notes?: boolean
}

export interface TestTopicSummary {
  topic_id: number
  total: number
  correct: number
  // Nota de repaso 0–10 que recibió el SM-2 de ese tema
  review_score: number | null
  applied: boolean
}

export interface TestDetail {
  test: TestAttempt
  questions: TestQuestion[]
  topic_summary?: TestTopicSummary[]
  // Solo al crear un test con reparto: grupos sin preguntas suficientes
  shortfall?: { category_ids: number[]; requested: number; available: number }[]
}

export interface AccuracyStat {
  total: number
  correct: number
}

// Versión ligera de una pregunta (sin enunciado ni opciones) para contar por tema/bloque
export interface QuestionSummary {
  id: number
  exam_id: number | string | null
  topic_id: number | null
  category_id: number | null
  category_name: string | null
}

export interface TestStats {
  // Resumen de todos los tests corregidos (el historial va paginado)
  summary?: { completed: number; last_score: number | null; avg_last5: number | null }
  by_topic: (AccuracyStat & { topic_id: number; topic_title: string | null; topic_number: number | null })[]
  by_category: (AccuracyStat & { category_id: number; category_name: string | null })[]
  untagged: AccuracyStat
  // Aciertos según entre cuántas opciones se dudaba (candidates = 1: sin dudas).
  // in_candidates: veces que la correcta estaba entre las candidatas.
  by_doubt: (AccuracyStat & { candidates: number; in_candidates: number })[]
}

// ─── Apuntes ──────────────────────────────────────────────────────────────────

// Documento del editor (ProseMirror/TipTap) en JSON
export interface NoteNode {
  type?: string
  attrs?: Record<string, unknown>
  content?: NoteNode[]
  marks?: { type: string; attrs?: Record<string, unknown> }[]
  text?: string
}

export interface NoteDoc {
  type: 'doc'
  content?: NoteNode[]
}

export interface TopicNote {
  topic_id: number
  // null mientras el tema no tiene apuntes guardados
  content: NoteDoc | null
  // Sube con cada guardado; se envía de vuelta para detectar ediciones desde otra ventana
  revision: number
  word_count: number
  updated_at: string | null
}

// Repaso espaciado de una pregunta fallada: aprendida al acertarla en todos los plazos
export interface FailureProgress {
  step: number
  steps_total: number
  due_date: string | null
  lapses: number
  learned: boolean
}

export type NoteMeta = Pick<TopicNote, 'topic_id' | 'revision' | 'word_count' | 'updated_at'>

export interface NoteSummary {
  topic_id: number
  word_count: number
  updated_at: string
  preview: string
}

// Un documento del editor es el apunte de un tema o un anexo
export type NoteKind = 'topic' | 'annex'

export interface NoteRef {
  kind: NoteKind
  id: number
}

export interface NoteSearchResult {
  kind: NoteKind
  // Tema o anexo donde se encontró el texto
  id: number
  topic_id: number | null
  snippet: string
  updated_at: string
}

// Anexo: fuente de información (la Constitución, una ley…) que amplía un tema
export interface AnnexSummary {
  id: number
  // Tema del que cuelga (null = suelto)
  topic_id: number | null
  title: string
  word_count: number
  updated_at: string
  preview: string
}

export interface Annex {
  id: number
  topic_id: number | null
  title: string
  content: NoteDoc | null
  revision: number
  word_count: number
  updated_at: string | null
}

// Destino de un enlace entre apuntes: un documento y, opcionalmente, un fragmento de su texto
export interface NoteLinkAttrs {
  kind: NoteKind
  id: number
  // Texto enlazado en el destino ('' = el documento entero) y el contexto que lo localiza
  quote: string
  prefix: string
  suffix: string
}

export type NoteFailureSkipReason = 'not_found' | 'no_topic' | 'already'

export interface SendFailuresResult {
  added: { question_id: number; topic_id: number }[]
  skipped: { question_id: number; reason: NoteFailureSkipReason }[]
}
