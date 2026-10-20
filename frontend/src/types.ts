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

export interface UserTopic {
  // user_topics columns
  id: number
  user_id: number
  topic_id: number
  status: 'not_started' | 'in_progress' | 'mastered'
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
  // score del repaso de hoy (null si no se ha repasado hoy)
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
  topic_id: number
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
  source: 'self' | 'academia'
  new_interval_days: number
  new_ease_factor: string
  created_at: string
}

export interface UserPreferences {
  pomodoro_enabled?: string
  daily_topics_goal?: string
  daily_plan_date?: string
  daily_plan_ids?: string
  study_by_blocks?: string  // '1' = sí, '0' = no
  email_daily_digest?: string  // '0' = desactivado (activado por defecto si no existe)
  initial_progress_done?: string
  [key: string]: string | undefined
}

export interface Exam {
  id: number
  // Presente cuando el resultado viene del join con user_exams (GET /api/exams)
  exam_id?: number
  name: string
  description: string | null
  exam_date: string | null
  topics_per_draw: number | null
  topics_to_develop: number | null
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
