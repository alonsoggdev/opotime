import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { clearStoredToken, getStoredToken, storeToken } from '../services/api'
import { googleAuth as googleAuthRequest, login as loginRequest, logout as logoutRequest, me as meRequest, register as registerRequest } from '../services/auth'
import type { LoginCredentials } from '../services/auth'
import type { AccessState, User } from '../types'
import { AuthContext } from './auth'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(() => getStoredToken())
  const [user, setUser] = useState<User | null>(null)
  const [access, setAccess] = useState<AccessState | null>(null)
  const [loading, setLoading] = useState(() => getStoredToken() !== null)

  // Comprueba el token guardado con /me. Sin token no hay nada que comprobar: el estado inicial ya es
  // "sin sesión" (y loading arranca en false).
  function loadSession(storedToken: string, isCurrent: () => boolean = () => true): Promise<void> {
    return meRequest()
      .then((response) => {
        if (!isCurrent()) return
        setToken(storedToken)
        setUser(response.user)
        setAccess(response.access)
      })
      .catch(() => {
        if (!isCurrent()) return
        clearStoredToken()
        setToken(null)
        setUser(null)
        setAccess(null)
      })
      .finally(() => {
        if (isCurrent()) setLoading(false)
      })
  }

  async function refreshSession() {
    const storedToken = getStoredToken()

    if (!storedToken) {
      setToken(null)
      setUser(null)
      setAccess(null)
      setLoading(false)
      return
    }

    await loadSession(storedToken)
  }

  useEffect(() => {
    const storedToken = getStoredToken()
    if (!storedToken) return
    let current = true
    void loadSession(storedToken, () => current)
    return () => { current = false }
  }, [])

  async function login(credentials: LoginCredentials) {
    const session = await loginRequest(credentials)
    storeToken(session.token, credentials.remember)
    setToken(session.token)
    setUser(session.user)
    setAccess(session.access)
    return session.access
  }

  async function loginWithGoogle(credential: string, remember = false) {
    const session = await googleAuthRequest(credential, remember)
    storeToken(session.token, remember)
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
      clearStoredToken()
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
