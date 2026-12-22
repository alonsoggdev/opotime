import { useSyncExternalStore } from 'react'

// Tema claro / oscuro. Se guarda en este navegador; sin elección guardada sigue al sistema.
// index.html aplica la clase antes de pintar para que no haya destello claro al cargar.
export type Theme = 'light' | 'dark'

const STORAGE_KEY = 'theme'
const listeners = new Set<() => void>()
// Copia en memoria por si el navegador no deja usar localStorage
let memoryTheme: Theme | null = null

function readStored(): Theme | null {
  try {
    const value = localStorage.getItem(STORAGE_KEY)
    return value === 'light' || value === 'dark' ? value : memoryTheme
  } catch {
    return memoryTheme
  }
}

function systemTheme(): Theme {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

function currentTheme(): Theme {
  return readStored() ?? systemTheme()
}

function applyTheme(theme: Theme) {
  const root = document.documentElement
  root.classList.toggle('dark', theme === 'dark')
  root.style.colorScheme = theme
}

function emit() {
  applyTheme(currentTheme())
  listeners.forEach((l) => l())
}

if (typeof window !== 'undefined') {
  applyTheme(currentTheme())
  // Cambio del tema del sistema (solo importa si no hay elección guardada)
  window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', () => {
    if (!readStored()) emit()
  })
  // Al imprimir (o guardar en PDF) siempre en claro
  window.addEventListener('beforeprint', () => applyTheme('light'))
  window.addEventListener('afterprint', () => applyTheme(currentTheme()))
  // Cambio desde otra pestaña
  window.addEventListener('storage', (e) => {
    if (e.key === STORAGE_KEY) emit()
  })
}

export function setTheme(theme: Theme) {
  memoryTheme = theme
  try { localStorage.setItem(STORAGE_KEY, theme) } catch { /* sin almacenamiento */ }
  emit()
}

function subscribe(listener: () => void) {
  listeners.add(listener)
  return () => { listeners.delete(listener) }
}

export function useTheme() {
  const theme = useSyncExternalStore(subscribe, currentTheme, () => 'light' as Theme)
  return {
    theme,
    isDark: theme === 'dark',
    toggleTheme: () => setTheme(theme === 'dark' ? 'light' : 'dark'),
  }
}
