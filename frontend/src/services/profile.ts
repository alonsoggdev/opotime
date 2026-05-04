import { apiFetch } from './api'

export async function changePassword(currentPassword: string, newPassword: string): Promise<void> {
  await apiFetch<{ message: string }>('/profile/password', {
    method: 'POST',
    body: JSON.stringify({ current_password: currentPassword, new_password: newPassword }),
  })
}

export async function resetAllData(): Promise<void> {
  await apiFetch<{ message: string }>('/profile/data', { method: 'DELETE' })
}
