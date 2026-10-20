import { apiFetch } from './api'
import type { AuthSession, User, AccessState } from '../types'

export interface Credentials {
  email: string
  password: string
}

export interface LoginCredentials extends Credentials {
  remember: boolean
}

export interface MeResponse {
  user: User
  access: AccessState
}

export async function register(credentials: Credentials): Promise<void> {
  await apiFetch('/auth/register', {
    method: 'POST',
    body: JSON.stringify(credentials),
  })
}

export async function login(credentials: LoginCredentials): Promise<AuthSession> {
  return apiFetch<AuthSession>('/auth/login', {
    method: 'POST',
    body: JSON.stringify(credentials),
  })
}

export async function me(): Promise<MeResponse> {
  return apiFetch<MeResponse>('/me')
}

export async function googleAuth(credential: string, remember: boolean): Promise<AuthSession> {
  return apiFetch<AuthSession>('/auth/google', {
    method: 'POST',
    body: JSON.stringify({ credential, remember }),
  })
}

export async function logout(): Promise<void> {
  await apiFetch('/auth/logout', {
    method: 'POST',
  })
}
