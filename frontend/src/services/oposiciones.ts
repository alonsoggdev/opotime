import { apiFetch } from './api'
import type { Oposicion } from '../types'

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

export async function saveUserOposicion(oposicionId: number): Promise<void> {
  await apiFetch('/profile/oposicion', {
    method: 'PATCH',
    body: JSON.stringify({ oposicion_id: oposicionId }),
  })
}
