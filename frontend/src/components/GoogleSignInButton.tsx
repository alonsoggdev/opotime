import { useEffect, useRef } from 'react'
import { useTheme } from '../utils/theme'

interface Props {
  onCredential: (credential: string) => void
  text?: 'signin_with' | 'signup_with' | 'continue_with'
}

declare global {
  interface Window {
    google?: {
      accounts: {
        id: {
          initialize: (config: object) => void
          renderButton: (element: HTMLElement, config: object) => void
        }
      }
    }
  }
}

export function GoogleSignInButton({ onCredential, text = 'continue_with' }: Props) {
  const containerRef = useRef<HTMLDivElement>(null)
  const callbackRef = useRef(onCredential)
  const { isDark } = useTheme()
  useEffect(() => {
    callbackRef.current = onCredential
  }, [onCredential])

  useEffect(() => {
    function init() {
      if (!containerRef.current || !window.google?.accounts?.id) return

      window.google.accounts.id.initialize({
        client_id: import.meta.env.VITE_GOOGLE_CLIENT_ID as string,
        callback: (response: { credential: string }) => callbackRef.current(response.credential),
      })

      window.google.accounts.id.renderButton(containerRef.current, {
        theme: isDark ? 'filled_black' : 'outline',
        size: 'large',
        width: containerRef.current.clientWidth || 360,
        text,
        locale: 'es',
      })
    }

    const scriptId = 'google-gsi-script'
    const existing = document.getElementById(scriptId)

    if (existing) {
      if (window.google?.accounts?.id) {
        init()
      } else {
        existing.addEventListener('load', init)
        return () => existing.removeEventListener('load', init)
      }
      return
    }

    const script = document.createElement('script')
    script.id = scriptId
    script.src = 'https://accounts.google.com/gsi/client'
    script.async = true
    script.defer = true
    script.onload = init
    document.head.appendChild(script)
  }, [text, isDark])

  return <div ref={containerRef} className="w-full" />
}
