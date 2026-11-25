import { apiFetch } from './api'
import type { UserPreferences } from '../types'

export async function fetchPreferences(): Promise<{ preferences: UserPreferences }> {
  return apiFetch<{ preferences: UserPreferences }>('/preferences')
}

export async function updatePreference(
  key: string,
  value: string,
): Promise<{ key: string; value: string }> {
  return apiFetch<{ key: string; value: string }>(`/preferences/${key}`, {
    method: 'PUT',
    body: JSON.stringify({ value }),
  })
}
