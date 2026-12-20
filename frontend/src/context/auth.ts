import { createContext, useContext } from 'react'
import type { LoginCredentials } from '../services/auth'
import type { AccessState, User } from '../types'

// Sesión del usuario: el contexto y su hook (el proveedor está en AuthContext.tsx)
export interface AuthContextValue {
  token: string | null
  user: User | null
  access: AccessState | null
  loading: boolean
  login: (credentials: LoginCredentials) => Promise<AccessState>
  loginWithGoogle: (credential: string, remember?: boolean) => Promise<AccessState>
  register: (credentials: { email: string; password: string }) => Promise<void>
  logout: () => Promise<void>
  refreshSession: () => Promise<void>
}

export const AuthContext = createContext<AuthContextValue | null>(null)

export function useAuth() {
  const context = useContext(AuthContext)

  if (!context) {
    throw new Error('useAuth must be used within AuthProvider')
  }

  return context
}
