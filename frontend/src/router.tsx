import { Suspense, lazy, useEffect, useState } from 'react'
import { useAuth } from './context/AuthContext'
import { stripBase, withBase } from './basePath'
import { AppShell } from './components/AppShell'
import { Dashboard } from './pages/Dashboard'
import { Topics } from './pages/Topics'
import { MockExams } from './pages/MockExams'
import { Tests } from './pages/Tests'
import { Practice } from './pages/Practice'
import { StudyCalendar } from './pages/StudyCalendar'
import { Help } from './pages/Help'
import { Settings } from './pages/Settings'
import { Login } from './pages/Login'
import { Register } from './pages/Register'
import { Subscription } from './pages/Subscription'
import { Onboarding } from './pages/Onboarding'
import { OposicionSettings } from './pages/OposicionSettings'
import { OAuthAuthorize } from './pages/OAuthAuthorize'

// El editor de apuntes pesa bastante: solo se descarga al abrir la pestaña
const Notes = lazy(() => import('./pages/Notes').then((m) => ({ default: m.Notes })))

export function navigate(path: string) {
  const target = withBase(path)

  if (window.location.pathname === target) {
    return
  }

  window.history.pushState({}, '', target)
  window.dispatchEvent(new PopStateEvent('popstate'))
}

export function usePathname() {
  const [pathname, setPathname] = useState(stripBase(window.location.pathname))

  useEffect(() => {
    const handler = () => setPathname(stripBase(window.location.pathname))

    window.addEventListener('popstate', handler)
    return () => window.removeEventListener('popstate', handler)
  }, [])

  return pathname
}

// Página a la que volver tras iniciar sesión (p. ej. la aprobación de un asistente de IA)
const AFTER_LOGIN_KEY = 'after_login_path'

function rememberAfterLogin(path: string) {
  try { sessionStorage.setItem(AFTER_LOGIN_KEY, path) } catch { /* sin almacenamiento */ }
}

function takeAfterLogin(): string | null {
  try {
    const path = sessionStorage.getItem(AFTER_LOGIN_KEY)
    sessionStorage.removeItem(AFTER_LOGIN_KEY)
    // Solo rutas internas
    return path && path.startsWith('/') && !path.startsWith('//') ? path : null
  } catch {
    return null
  }
}

function LoadingScreen() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-950 text-slate-100">
      <div className="rounded-3xl border border-white/10 bg-white/5 px-6 py-4 text-sm font-medium tracking-wide text-slate-200 shadow-2xl shadow-cyan-950/30">
        Cargando...
      </div>
    </div>
  )
}

export function AppRouter() {
  const pathname = usePathname()
  const { token, user, access, loading } = useAuth()

  const needsOnboarding = Boolean(token && access?.has_access && user && !user.oposicion_id)

  useEffect(() => {
    if (loading) {
      return
    }

    if (!token) {
      if (pathname === '/oauth/authorize') {
        rememberAfterLogin(pathname + window.location.search)
      }
      if (pathname !== '/login' && pathname !== '/register') {
        navigate('/login')
      }
      return
    }

    if (access?.has_access && !needsOnboarding) {
      const pending = takeAfterLogin()
      if (pending) {
        navigate(pending)
        return
      }
    }

    if (access && !access.has_access && pathname !== '/subscription') {
      navigate('/subscription')
      return
    }

    if (needsOnboarding && pathname !== '/onboarding') {
      navigate('/onboarding')
      return
    }

    if (!needsOnboarding && pathname === '/onboarding') {
      navigate('/dashboard')
      return
    }

    if (access?.has_access && !needsOnboarding && (pathname === '/login' || pathname === '/register' || pathname === '/subscription')) {
      navigate('/dashboard')
    }
  }, [access, loading, needsOnboarding, pathname, token])

  if (loading) {
    return <LoadingScreen />
  }

  if (!token) {
    if (pathname === '/register') {
      return <Register />
    }

    return <Login />
  }

  if (access && !access.has_access) {
    return <Subscription />
  }

  if (needsOnboarding || pathname === '/onboarding') {
    return <Onboarding />
  }

  if (pathname === '/register') {
    return <Register />
  }

  if (pathname === '/subscription') {
    return <Subscription />
  }

  if (pathname === '/oauth/authorize') {
    return <OAuthAuthorize />
  }

  if (pathname === '/oposicion') {
    return <AppShell><OposicionSettings /></AppShell>
  }

  if (pathname === '/topics') {
    return <AppShell><Topics /></AppShell>
  }

  if (pathname === '/notes') {
    return (
      <AppShell>
        <Suspense fallback={<div className="p-10 text-center text-sm text-on-surface-variant">Cargando editor…</div>}>
          <Notes />
        </Suspense>
      </AppShell>
    )
  }

  if (pathname === '/mock-exams') {
    return <AppShell><MockExams /></AppShell>
  }

  if (pathname === '/tests') {
    return <AppShell><Tests /></AppShell>
  }

  if (pathname === '/calendario') {
    return <AppShell><StudyCalendar /></AppShell>
  }

  if (pathname === '/practica') {
    return <AppShell><Practice /></AppShell>
  }

  if (pathname === '/help') {
    return <AppShell><Help /></AppShell>
  }

  if (pathname === '/settings') {
    return <AppShell><Settings /></AppShell>
  }

  return <AppShell><Dashboard /></AppShell>
}
