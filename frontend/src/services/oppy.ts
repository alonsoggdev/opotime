import { apiFetch } from './api'

// ─── Tipos ────────────────────────────────────────────────────────────────────

export interface OppyTopicStat {
  topic_id: number
  title: string | null
  topic_number: number | null
  category_name?: string | null
  total: number
  correct: number
  wrong: number
  blank: number
  accuracy: number
}

export interface OppyFailedQuestion {
  question_id: number
  statement: string
  topic_id: number | null
  topic_title: string | null
  topic_number: number | null
  times_seen: number
  times_failed: number
  last_result: 'correct' | 'wrong' | 'blank' | null
}

export interface OppyOverview {
  tests_completed: number
  average_score: number | null
  recent_average: number | null
  questions_in_bank: number
  accuracy: number | null
  weak_topics: OppyTopicStat[]
  weak_blocks: { category_id: number; category_name: string; accuracy: number; total: number }[]
  most_failed: OppyFailedQuestion[]
  tips: string[]
}

export interface OppyNote {
  id: number
  author: string
  title: string | null
  body: string
  topic_ids: number[]
  test_attempt_id: number | null
  read_at: string | null
  created_at: string
}

export type AiProvider = 'anthropic' | 'openai'

export interface AiSettings {
  configured: boolean
  provider: AiProvider | null
  model: string | null
  key_hint: string | null
  default_models: Record<AiProvider, string>
  // false si el servidor no tiene clave de cifrado (no se pueden guardar claves)
  available: boolean
}

export interface OppyState {
  overview: OppyOverview
  notes: OppyNote[]
  ai: AiSettings
  mcp: { url: string; connections: number }
}

export interface TestInsightTopic {
  topic_id: number | null
  title: string | null
  topic_number: number | null
  total: number
  correct: number
  wrong: number
  blank: number
  failed: number
  accuracy: number
}

export interface TestInsights {
  headline: string
  tips: string[]
  suggested_topic_ids: number[]
  topics: TestInsightTopic[]
  repeated_failures: (Pick<OppyFailedQuestion, 'question_id' | 'statement' | 'topic_id' | 'topic_title' | 'topic_number'> & {
    times_failed_before: number
    times_seen_before: number
  })[]
  previous_average: number | null
}

export interface ChatMessage {
  role: 'user' | 'assistant'
  content: string
}

export interface McpConnection {
  id: number
  name: string
  type: 'oauth' | 'token'
  last_used_at: string | null
  created_at: string
}

// ─── Llamadas ─────────────────────────────────────────────────────────────────

export const fetchOppy = (): Promise<OppyState> => apiFetch('/oppy')

export const fetchTestInsights = (testId: number): Promise<TestInsights> => apiFetch(`/tests/${testId}/insights`)

export const markOppyNotesRead = (ids?: number[]): Promise<void> =>
  apiFetch('/oppy/notes/read', { method: 'POST', body: JSON.stringify({ ids: ids ?? [] }) })

export const deleteOppyNote = (id: number): Promise<void> => apiFetch(`/oppy/notes/${id}`, { method: 'DELETE' })

export const saveAiSettings = (payload: { provider: AiProvider; model?: string; api_key?: string }): Promise<AiSettings> =>
  apiFetch('/oppy/ai', { method: 'PUT', body: JSON.stringify(payload) })

export const deleteAiSettings = (): Promise<void> => apiFetch('/oppy/ai', { method: 'DELETE' })

export const chatWithOppy = (messages: ChatMessage[], testId?: number): Promise<{ reply: string; model: string }> =>
  apiFetch('/oppy/chat', { method: 'POST', body: JSON.stringify({ messages, test_id: testId }) })

export const fetchMcpConnections = (): Promise<{ url: string; connections: McpConnection[] }> => apiFetch('/mcp/connections')

export const createMcpToken = (name: string): Promise<{ id: number; token: string; url: string }> =>
  apiFetch('/mcp/tokens', { method: 'POST', body: JSON.stringify({ name }) })

export const revokeMcpConnection = (id: number): Promise<void> => apiFetch(`/mcp/connections/${id}`, { method: 'DELETE' })

export const fetchOAuthConsent = (query: string): Promise<{ client_name: string; redirect_host: string }> =>
  apiFetch(`/oauth/authorize?${query}`)

export const submitOAuthConsent = (params: Record<string, string>, approve: boolean): Promise<{ redirect_url: string }> =>
  apiFetch('/oauth/authorize', { method: 'POST', body: JSON.stringify({ ...params, approve }) })
