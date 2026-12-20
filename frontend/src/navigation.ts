import { useEffect, useState } from 'react'
import { stripBase, withBase } from './basePath'

// Navegación de la SPA (history API) y ruta actual. Fuera de router.tsx para que ese archivo solo
// exporte componentes (Fast Refresh).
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
