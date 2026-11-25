import { useEffect, useState } from 'react'
import { fetchOAuthConsent, submitOAuthConsent } from '../services/oppy'
import { OppyAvatar } from '../components/Oppy'
import { useAuth } from '../context/AuthContext'

// Pantalla de consentimiento: el asistente de IA del usuario (Claude, ChatGPT…) pide conectarse
// al MCP de OpoTime. Llega aquí desde /oauth/authorize del backend, ya con la sesión iniciada.
export function OAuthAuthorize() {
  const { user } = useAuth()
  const query = window.location.search.slice(1)
  const params = Object.fromEntries(new URLSearchParams(query))
  const [info, setInfo] = useState<{ client_name: string; redirect_host: string } | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [sending, setSending] = useState(false)

  useEffect(() => {
    fetchOAuthConsent(query).then(setInfo).catch((e: Error) => setError(e.message))
  }, [query])

  async function answer(approve: boolean) {
    setSending(true)
    try {
      const { redirect_url } = await submitOAuthConsent(params, approve)
      window.location.assign(redirect_url)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se ha podido completar la conexión')
      setSending(false)
    }
  }

  return (
    <div className="min-h-screen bg-surface flex items-center justify-center px-4">
      <div className="w-full max-w-md bg-surface-container-lowest rounded-2xl p-6 space-y-5 shadow-sm">
        <div className="flex items-center gap-3">
          <OppyAvatar size={52} />
          <h1 className="text-xl font-extrabold font-headline text-on-surface">Conectar con OpoTime</h1>
        </div>

        {error ? (
          <p className="text-sm text-error">{error}</p>
        ) : !info ? (
          <p className="text-sm text-on-surface-variant">Cargando…</p>
        ) : (
          <>
            <p className="text-sm text-on-surface">
              <b>{info.client_name}</b> quiere acceder a tu cuenta de OpoTime ({user?.email}).
            </p>
            <ul className="text-sm text-on-surface-variant space-y-1.5">
              <li className="flex gap-2"><span className="material-symbols-outlined text-base text-primary">check</span>Ver tus temas, tests, notas y las preguntas que más fallas</li>
              <li className="flex gap-2"><span className="material-symbols-outlined text-base text-primary">check</span>Dejarte mensajes que Oppy te mostrará en la app</li>
              <li className="flex gap-2"><span className="material-symbols-outlined text-base text-outline">block</span>No puede cambiar ni borrar tus datos, ni ver tu contraseña</li>
            </ul>
            <p className="text-xs text-on-surface-variant">
              Volverás a {info.redirect_host}. Puedes desconectarlo cuando quieras en Ajustes → Oppy e IA.
            </p>
            <div className="flex gap-2">
              <button
                type="button"
                disabled={sending}
                onClick={() => answer(false)}
                className="flex-1 py-2.5 rounded-xl border border-outline-variant text-sm font-semibold text-on-surface-variant hover:bg-surface-container disabled:opacity-50"
              >
                Cancelar
              </button>
              <button
                type="button"
                disabled={sending}
                onClick={() => answer(true)}
                className="flex-1 py-2.5 rounded-xl signature-gradient text-on-primary text-sm font-bold disabled:opacity-50"
              >
                {sending ? 'Conectando…' : 'Permitir'}
              </button>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
