// La app vive bajo /app (ver `base` en vite.config.ts). El resto de rutas del
// código se escriben sin prefijo (/dashboard, /login…) y se traducen aquí.
const BASE_URL = import.meta.env.BASE_URL
export const BASE_PATH = BASE_URL.replace(/\/$/, '')

// '/dashboard' → '/app/dashboard'
export function withBase(path: string): string {
  return BASE_PATH + path
}

// '/app/dashboard' → '/dashboard'; '/app' o '/app/' → '/'
export function stripBase(pathname: string): string {
  if (BASE_PATH && (pathname === BASE_PATH || pathname.startsWith(BASE_PATH + '/'))) {
    return pathname.slice(BASE_PATH.length) || '/'
  }
  return pathname
}

// 'assets/img/logo.svg' → '/app/assets/img/logo.svg'
export function assetUrl(path: string): string {
  return BASE_URL + path.replace(/^\//, '')
}
