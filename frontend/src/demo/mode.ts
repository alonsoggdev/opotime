import { stripBase, withBase } from '../basePath'

// Demo pública (/app/demo): la app de verdad con datos inventados, sin cuenta y sin servidor.
// El modo se decide una sola vez al cargar la página y vive en sessionStorage, así que solo afecta a esta
// pestaña y no toca la sesión de quien ya tenga cuenta.
const DEMO_KEY = 'demo_mode'

// Entrar en cualquiera de estas páginas saca de la demo
const REAL_ACCOUNT_PATHS = ['/login', '/register', '/subscription', '/oauth/authorize']

function detectDemo(): boolean {
  const path = stripBase(window.location.pathname).replace(/(.)\/$/, '$1')
  if (path === '/demo') {
    try { sessionStorage.setItem(DEMO_KEY, '1') } catch { /* sin almacenamiento: dura hasta recargar */ }
    window.history.replaceState({}, '', withBase('/dashboard'))
    return true
  }
  try {
    if (REAL_ACCOUNT_PATHS.includes(path)) sessionStorage.removeItem(DEMO_KEY)
    return sessionStorage.getItem(DEMO_KEY) === '1'
  } catch {
    return false
  }
}

export const IS_DEMO = detectDemo()

export const DEMO_STATE_KEY = 'demo_state'
export const DEMO_BLOCKED_EVENT = 'demo-blocked'

// Recarga la página para no arrastrar nada de la demo (cachés, sesión de estudio…)
export function leaveDemo(url: string) {
  try {
    for (const key of [DEMO_KEY, DEMO_STATE_KEY, 'opoTime-session']) sessionStorage.removeItem(key)
  } catch { /* sin almacenamiento */ }
  window.location.assign(url)
}
