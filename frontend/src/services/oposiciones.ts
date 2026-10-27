import { apiFetch } from './api'
import type { CasePracticeConfig, ExamType, LanguageConfig, Oposicion, TestBlockGroup } from '../types'

export interface SuggestedTopic {
  title: string
  topic_number: number
  category: string | null
  category_id: number | null
}

export async function fetchOposiciones(): Promise<Oposicion[]> {
  const res = await apiFetch<{ oposiciones: Oposicion[] }>('/oposiciones')
  return res.oposiciones
}

export async function searchOposiciones(q: string): Promise<Oposicion[]> {
  const res = await apiFetch<{ oposiciones: Oposicion[] }>(`/oposiciones/search?q=${encodeURIComponent(q)}`)
  return res.oposiciones
}

export async function createOposicion(name: string): Promise<Oposicion> {
  const res = await apiFetch<{ oposicion: Oposicion }>('/oposiciones', {
    method: 'POST',
    body: JSON.stringify({ name }),
  })
  return res.oposicion
}

export async function fetchSuggestedTopics(oposicionId: number): Promise<SuggestedTopic[]> {
  const res = await apiFetch<{ topics: SuggestedTopic[] }>(`/oposiciones/${oposicionId}/suggested-topics`)
  return res.topics
}

// Prueba de la estructura habitual de una oposición (de otro usuario), con sus temas propios.
// includes referencia otras pruebas de la sugerencia por su posición.
export interface SuggestedPrueba {
  name: string
  type: ExamType
  position: number
  is_eliminatory: boolean
  exam_date: string | null
  topics_per_draw: number | string | null
  topics_to_develop: number | string | null
  test_question_count: number | string | null
  test_options_count: number | string | null
  test_penalty: number | string | null
  test_duration_minutes: number | string | null
  test_block_distribution: TestBlockGroup[] | null
  config: CasePracticeConfig | LanguageConfig | null
  includes: { position: number | null; category_id: number | null }[]
  topics: SuggestedTopic[]
}

export async function fetchSuggestedProcess(oposicionId: number): Promise<SuggestedPrueba[]> {
  const res = await apiFetch<{ pruebas: SuggestedPrueba[] }>(`/oposiciones/${oposicionId}/suggested-process`)
  return res.pruebas
}

export async function saveUserOposicion(oposicionId: number): Promise<void> {
  await apiFetch('/profile/oposicion', {
    method: 'PATCH',
    body: JSON.stringify({ oposicion_id: oposicionId }),
  })
}
