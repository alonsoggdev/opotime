import { IS_DEMO } from '../demo/mode'

const API_BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8080/api'

export class ApiError extends Error {
  status: number
  payload: unknown

  constructor(message: string, status: number, payload: unknown) {
    super(message)
    this.status = status
    this.payload = payload
  }
}

const TOKEN_KEY = 'auth_token'

// "Remember me" sessions live in localStorage; otherwise in sessionStorage, cleared when the browser closes.
export function getStoredToken(): string | null {
  // La demo no usa (ni toca) la sesión de verdad
  if (IS_DEMO) return 'demo'
  return localStorage.getItem(TOKEN_KEY) ?? sessionStorage.getItem(TOKEN_KEY)
}

export function storeToken(value: string, remember: boolean) {
  clearStoredToken()
  ;(remember ? localStorage : sessionStorage).setItem(TOKEN_KEY, value)
}

export function clearStoredToken() {
  if (IS_DEMO) return
  localStorage.removeItem(TOKEN_KEY)
  sessionStorage.removeItem(TOKEN_KEY)
}

function token(): string | null {
  return getStoredToken()
}

function extractMessage(payload: unknown): string {
  if (typeof payload === 'string' && payload.trim() !== '') {
    return payload
  }

  if (typeof payload === 'object' && payload !== null) {
    const data = payload as Record<string, unknown>

    if (typeof data.message === 'string' && data.message.trim() !== '') {
      return data.message
    }

    const messages = data.messages
    if (messages && typeof messages === 'object') {
      const first = Object.values(messages as Record<string, unknown>).flat().find((item) => typeof item === 'string')
      if (typeof first === 'string') {
        return first
      }
    }

    const errors = data.error
    if (typeof errors === 'string' && errors.trim() !== '') {
      return errors
    }
  }

  return 'Request failed'
}

export async function apiFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  if (IS_DEMO) {
    const { demoFetch } = await import('../demo/server')
    return await demoFetch(path, options) as T
  }

  const headers = new Headers(options.headers)

  headers.set('Accept', 'application/json')

  const storedToken = token()
  if (storedToken) {
    headers.set('Authorization', `Bearer ${storedToken}`)
  }

  if (options.body && !(options.body instanceof FormData)) {
    headers.set('Content-Type', 'application/json')
  }

  const response = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers,
  })

  const contentType = response.headers.get('content-type') ?? ''
  const payload = contentType.includes('application/json')
    ? await response.json()
    : await response.text()

  if (!response.ok) {
    throw new ApiError(extractMessage(payload), response.status, payload)
  }

  return payload as T
}
