import type { ReactNode } from 'react'
import { useAuth } from '../context/AuthContext'
import { navigate, usePathname } from '../router'

const NAV = [
  { label: 'Hoy',        icon: 'today',     path: '/dashboard'  },
  { label: 'Temas',      icon: 'menu_book', path: '/topics'     },
  { label: 'Simulacros', icon: 'quiz',      path: '/mock-exams' },
  { label: 'Ayuda',      icon: 'help',      path: '/help'       },
]

export function AppShell({ children }: { children: ReactNode }) {
  const { user, logout } = useAuth()
  const pathname = usePathname()

  async function handleLogout() {
    await logout()
    navigate('/login')
  }

  function isActive(path: string) {
    if (path === '/dashboard') return pathname === '/dashboard' || pathname === '/'
    return pathname === path
  }

  return (
    <div className="bg-surface text-on-surface min-h-screen md:flex">

      {/* ── Sidebar desktop ─────────────────────────────────────────── */}
      <aside className="hidden md:flex flex-col w-56 shrink-0 border-r border-outline-variant/50 bg-surface-container-lowest sticky top-0 h-screen">
        <div className="flex items-center gap-2 px-5 h-16 border-b border-outline-variant/50 shrink-0">
          <span
            className="material-symbols-outlined text-primary text-2xl"
            style={{ fontVariationSettings: "'FILL' 1" }}
          >
            school
          </span>
          <span className="font-headline font-bold text-primary tracking-tight">OpoTime</span>
        </div>

        <nav className="flex-1 p-3 space-y-0.5">
          {NAV.map((item) => {
            const active = isActive(item.path)
            return (
              <button
                key={item.path}
                type="button"
                onClick={() => navigate(item.path)}
                className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors text-left ${
                  active
                    ? 'bg-secondary-container text-on-secondary-container'
                    : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface'
                }`}
              >
                <span
                  className="material-symbols-outlined text-xl"
                  style={active ? { fontVariationSettings: "'FILL' 1" } : {}}
                >
                  {item.icon}
                </span>
                {item.label}
              </button>
            )
          })}
        </nav>

        <div className="p-3 border-t border-outline-variant/50 shrink-0">
          <p className="px-3 py-1.5 text-xs text-on-surface-variant truncate">{user?.email}</p>
          <button
            type="button"
            onClick={handleLogout}
            className="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container hover:text-on-surface transition-colors"
          >
            <span className="material-symbols-outlined text-xl">logout</span>
            Cerrar sesión
          </button>
        </div>
      </aside>

      {/* ── Columna principal ────────────────────────────────────────── */}
      <div className="flex flex-col flex-1 min-w-0">

        {/* Header + tab bar mobile */}
        <header className="md:hidden sticky top-0 z-10 bg-surface-container-lowest border-b border-outline-variant/50">
          <div className="flex items-center justify-between px-4 h-14">
            <div className="flex items-center gap-2">
              <span
                className="material-symbols-outlined text-primary text-xl"
                style={{ fontVariationSettings: "'FILL' 1" }}
              >
                school
              </span>
              <span className="font-headline font-bold text-primary tracking-tight">OpoTime</span>
            </div>
            <div className="flex items-center gap-3">
              <span className="text-xs text-on-surface-variant truncate max-w-[120px]">{user?.email}</span>
              <button
                type="button"
                onClick={handleLogout}
                className="flex items-center px-2.5 py-1.5 rounded-lg bg-surface-container text-on-surface-variant hover:bg-surface-container-high transition-colors"
              >
                <span className="material-symbols-outlined text-base">logout</span>
              </button>
            </div>
          </div>

          {/* Tabs */}
          <div className="flex">
            {NAV.map((item) => {
              const active = isActive(item.path)
              return (
                <button
                  key={item.path}
                  type="button"
                  onClick={() => navigate(item.path)}
                  className={`flex-1 flex items-center justify-center gap-2 py-2.5 text-sm font-semibold border-b-2 transition-colors ${
                    active
                      ? 'text-primary border-primary'
                      : 'text-on-surface-variant border-transparent hover:text-on-surface'
                  }`}
                >
                  <span
                    className="material-symbols-outlined text-lg"
                    style={active ? { fontVariationSettings: "'FILL' 1" } : {}}
                  >
                    {item.icon}
                  </span>
                  {item.label}
                </button>
              )
            })}
          </div>
        </header>

        <main className="flex-1">
          {children}
        </main>
      </div>
    </div>
  )
}
