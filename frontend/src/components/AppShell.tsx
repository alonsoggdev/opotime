import { useState } from 'react'
import type { ReactNode } from 'react'
import { useAuth } from '../context/auth'
import { navigate, usePathname } from '../navigation'
import { WhatsNewModal } from './WhatsNewModal'
import { OppyFloating } from './Oppy'
import { StudySessionHost } from './StudySessionHost'
import { useExams } from '../hooks/useExams'
import { hasDevelopment, hasTest } from '../utils/examFormat'
import { assetUrl } from '../basePath'
import { useTheme } from '../utils/theme'
import { IS_DEMO, leaveDemo } from '../demo/mode'
import { DemoBanner } from './DemoBanner'

const NAV = [
  { label: 'Hoy',        icon: 'today',           path: '/dashboard'  },
  { label: 'Calendario', icon: 'calendar_month',   path: '/calendario' },
  { label: 'Temas',      icon: 'menu_book',        path: '/topics'     },
  { label: 'Apuntes',    icon: 'edit_note',        path: '/notes'      },
  { label: 'Simulacros', icon: 'quiz',             path: '/mock-exams' },
  { label: 'Tests',      icon: 'checklist',        path: '/tests'      },
  { label: 'Práctica',   icon: 'cases',            path: '/practica'   },
  { label: 'Mi proceso', icon: 'school',           path: '/oposicion'  },
  { label: 'Ayuda',      icon: 'help',             path: '/help'       },
  { label: 'Ajustes',    icon: 'manage_accounts',  path: '/settings'   },
]

const COLLAPSE_KEY = 'sidebar_collapsed'

function readCollapsed(): boolean {
  try {
    return localStorage.getItem(COLLAPSE_KEY) === '1'
  } catch {
    return false
  }
}

export function AppShell({ children }: { children: ReactNode }) {
  const { user, logout } = useAuth()
  // Panel lateral plegado (solo iconos): se recuerda entre visitas
  const [collapsed, setCollapsed] = useState(readCollapsed)
  const { isDark, toggleTheme } = useTheme()
  const themeLabel = isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'

  function toggleCollapsed() {
    setCollapsed((cur) => {
      try { localStorage.setItem(COLLAPSE_KEY, cur ? '0' : '1') } catch { /* sin almacenamiento */ }
      return !cur
    })
  }

  const pathname = usePathname()
  const { data: examsData } = useExams()

  // Los simulacros de desarrollo y los tests solo se muestran si alguna prueba del proceso los incluye
  const examTypes = (examsData?.exams ?? []).map((e) => e.type)
  const nav = NAV.filter((item) => {
    if (item.path === '/mock-exams') return examTypes.some(hasDevelopment)
    if (item.path === '/tests') return examTypes.some(hasTest) || pathname === '/tests'
    if (item.path === '/practica') return examTypes.some((t) => t === 'caso_practico' || t === 'idiomas')
    return true
  })

  const logoutLabel = IS_DEMO ? 'Salir de la demo' : 'Cerrar sesión'

  async function handleLogout() {
    if (IS_DEMO) {
      leaveDemo('/')
      return
    }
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
      <aside className={`hidden md:flex flex-col shrink-0 border-r border-outline-variant/50 bg-surface-container-lowest sticky top-0 h-screen transition-[width] duration-200 ${collapsed ? 'w-[4.25rem]' : 'w-56'}`}>
        <div className={`flex items-center h-16 border-b border-outline-variant/50 shrink-0 ${collapsed ? 'justify-center' : 'gap-2.5 px-5'}`}>
          <img src={assetUrl('assets/img/logo-clean.svg')} alt="" className="h-9 w-auto dark:invert dark:hue-rotate-180" />
          {!collapsed && <span className="font-headline font-bold text-primary tracking-tight">OpoTime</span>}
        </div>

        <nav className="flex-1 p-3 space-y-0.5 overflow-y-auto">
          {nav.map((item) => {
            const active = isActive(item.path)
            return (
              <button
                key={item.path}
                type="button"
                onClick={() => navigate(item.path)}
                title={collapsed ? item.label : undefined}
                aria-label={item.label}
                className={`w-full flex items-center rounded-xl text-sm font-semibold transition-all text-left active:scale-[0.97] ${collapsed ? 'justify-center py-2.5' : 'gap-3 px-3 py-2.5'} ${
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
                {!collapsed && item.label}
              </button>
            )
          })}
        </nav>

        <div className="p-3 border-t border-outline-variant/50 shrink-0 space-y-0.5">
          {!collapsed && <p className="px-3 py-1.5 text-xs text-on-surface-variant truncate">{user?.email}</p>}
          <button
            type="button"
            onClick={toggleTheme}
            title={themeLabel}
            aria-label={themeLabel}
            aria-pressed={isDark}
            className={`w-full flex items-center rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container hover:text-on-surface active:scale-[0.97] transition-all ${collapsed ? 'justify-center py-2.5' : 'gap-3 px-3 py-2.5'}`}
          >
            <span className="material-symbols-outlined text-xl">{isDark ? 'light_mode' : 'dark_mode'}</span>
            {!collapsed && (isDark ? 'Modo claro' : 'Modo oscuro')}
          </button>
          <button
            type="button"
            onClick={handleLogout}
            title={collapsed ? logoutLabel : undefined}
            aria-label={logoutLabel}
            className={`w-full flex items-center rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container hover:text-on-surface active:scale-[0.97] transition-all ${collapsed ? 'justify-center py-2.5' : 'gap-3 px-3 py-2.5'}`}
          >
            <span className="material-symbols-outlined text-xl">logout</span>
            {!collapsed && logoutLabel}
          </button>
          <button
            type="button"
            onClick={toggleCollapsed}
            title={collapsed ? 'Desplegar el panel lateral' : 'Plegar el panel lateral'}
            aria-label={collapsed ? 'Desplegar el panel lateral' : 'Plegar el panel lateral'}
            aria-expanded={!collapsed}
            className={`w-full flex items-center rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container hover:text-on-surface active:scale-[0.97] transition-all ${collapsed ? 'justify-center py-2.5' : 'gap-3 px-3 py-2.5'}`}
          >
            <span className="material-symbols-outlined text-xl">{collapsed ? 'keyboard_double_arrow_right' : 'keyboard_double_arrow_left'}</span>
            {!collapsed && 'Plegar panel'}
          </button>
        </div>
      </aside>

      {/* ── Columna principal ────────────────────────────────────────── */}
      <div className="flex flex-col flex-1 min-w-0">
        {IS_DEMO && <DemoBanner />}

        {/* Header + tab bar mobile */}
        <header className="md:hidden sticky top-0 z-10 bg-surface-container-lowest border-b border-outline-variant/50">
          <div className="flex items-center justify-between px-4 h-14">
            <div className="flex items-center">
              <img src={assetUrl('assets/img/logo-lettering.svg')} alt="OpoTime" className="h-7 w-auto dark:invert dark:hue-rotate-180" />
            </div>
            <div className="flex items-center gap-3">
              <span className="text-xs text-on-surface-variant truncate max-w-[120px]">{user?.email}</span>
              <button
                type="button"
                onClick={toggleTheme}
                title={themeLabel}
                aria-label={themeLabel}
                aria-pressed={isDark}
                className="flex items-center px-2.5 py-1.5 rounded-lg bg-surface-container text-on-surface-variant hover:bg-surface-container-high active:scale-95 transition-all"
              >
                <span className="material-symbols-outlined text-base">{isDark ? 'light_mode' : 'dark_mode'}</span>
              </button>
              <button
                type="button"
                onClick={handleLogout}
                className="flex items-center px-2.5 py-1.5 rounded-lg bg-surface-container text-on-surface-variant hover:bg-surface-container-high active:scale-95 transition-all"
              >
                <span className="material-symbols-outlined text-base">logout</span>
              </button>
            </div>
          </div>

          {/* Tabs */}
          <div className="flex">
            {nav.map((item) => {
              const active = isActive(item.path)
              return (
                <button
                  key={item.path}
                  type="button"
                  onClick={() => navigate(item.path)}
                  title={item.label}
                  className={`flex-1 flex items-center justify-center py-3 border-b-2 transition-all active:scale-95 ${
                    active
                      ? 'text-primary border-primary'
                      : 'text-on-surface-variant border-transparent hover:text-on-surface'
                  }`}
                >
                  <span
                    className="material-symbols-outlined text-[22px]"
                    style={active ? { fontVariationSettings: "'FILL' 1" } : {}}
                  >
                    {item.icon}
                  </span>
                </button>
              )
            })}
          </div>
        </header>

        {/* pb-28: hueco para que el globo de Oppy no tape el final de la página */}
        <main className="flex-1 pb-28">
          {children}
        </main>
      </div>

      {/* Temporizador de estudio: visible en todas las pantallas mientras hay una sesión */}
      <StudySessionHost />

      {/* Oppy, la mascota que guía el estudio: siempre a mano en la esquina */}
      <OppyFloating />

      <WhatsNewModal />
    </div>
  )
}
