import { createContext, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { googleAuth as googleAuthRequest, login as loginRequest, logout as logoutRequest, me as meRequest, register as registerRequest } from '../services/auth'
import type { AccessState, User } from '../types'

interface AuthContextValue {
  token: string | null
  user: User | null
  access: AccessState | null
  loading: boolean
  login: (credentials: { email: string; password: string }) => Promise<AccessState>
  loginWithGoogle: (credential: string) => Promise<AccessState>
  register: (credentials: { email: string; password: string }) => Promise<void>
  logout: () => Promise<void>
  refreshSession: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(() => localStorage.getItem('auth_token'))
  const [user, setUser] = useState<User | null>(null)
  const [access, setAccess] = useState<AccessState | null>(null)
  const [loading, setLoading] = useState(true)

  async function refreshSession() {
    const storedToken = localStorage.getItem('auth_token')

    if (!storedToken) {
      setToken(null)
      setUser(null)
      setAccess(null)
      setLoading(false)
      return
    }

    try {
      const response = await meRequest()
      setToken(storedToken)
      setUser(response.user)
      setAccess(response.access)
    } catch {
      localStorage.removeItem('auth_token')
      setToken(null)
      setUser(null)
      setAccess(null)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void refreshSession()
  }, [])

  async function login(credentials: { email: string; password: string }) {
    const session = await loginRequest(credentials)
    localStorage.setItem('auth_token', session.token)
    setToken(session.token)
    setUser(session.user)
    setAccess(session.access)
    return session.access
  }

  async function loginWithGoogle(credential: string) {
    const session = await googleAuthRequest(credential)
    localStorage.setItem('auth_token', session.token)
    setToken(session.token)
    setUser(session.user)
    setAccess(session.access)
    return session.access
  }

  async function register(credentials: { email: string; password: string }) {
    await registerRequest(credentials)
  }

  async function logout() {
    try {
      await logoutRequest()
    } finally {
      localStorage.removeItem('auth_token')
      setToken(null)
      setUser(null)
      setAccess(null)
    }
  }

  return (
    <AuthContext.Provider
      value={{
        token,
        user,
        access,
        loading,
        login,
        loginWithGoogle,
        register,
        logout,
        refreshSession,
      }}
    >
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const context = useContext(AuthContext)

  if (!context) {
    throw new Error('useAuth must be used within AuthProvider')
  }

  return context
}
