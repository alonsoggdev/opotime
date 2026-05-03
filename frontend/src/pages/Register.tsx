import { useState } from 'react'
import type { FormEvent } from 'react'
import { GoogleSignInButton } from '../components/GoogleSignInButton'
import { useAuth } from '../context/AuthContext'
import { navigate } from '../router'

export function Register() {
  const { register, loginWithGoogle } = useAuth()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSubmitting(true)
    setError('')

    try {
      await register({ email, password })
      navigate('/login')
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'No se pudo registrar la cuenta')
    } finally {
      setSubmitting(false)
    }
  }

  async function handleGoogleCredential(credential: string) {
    setError('')
    try {
      await loginWithGoogle(credential)
      navigate('/dashboard')
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'No se pudo registrar con Google')
    }
  }

  return (
    <div className="bg-surface text-on-surface min-h-screen flex flex-col">
      <main className="flex-grow flex items-center justify-center px-6 py-12 md:py-24">
        <div className="max-w-6xl w-full grid grid-cols-1 md:grid-cols-12 overflow-hidden rounded-xl editorial-shadow">

          {/* Panel de marca con gradiente — oculto en móvil */}
          <div className="hidden md:flex md:col-span-5 signature-gradient flex-col justify-between p-10 md:p-16 relative overflow-hidden text-on-primary">
            <div className="relative z-10">
              <div className="flex items-center gap-2.5 mb-12">
                <img src="/assets/img/logo-clean.svg" alt="" className="h-9 w-auto brightness-0 invert" />
                <span className="text-xl font-extrabold tracking-tight font-headline">OpoTime</span>
              </div>
              <h2 className="font-headline text-4xl md:text-5xl font-extrabold leading-tight mb-6">
                El arquitecto de tu éxito en la oposición.
              </h2>
              <p className="text-on-primary/80 text-lg leading-relaxed max-w-sm mb-10">
                Planifica, repasa y mide tu progreso con la plataforma diseñada para opositores reales.
              </p>
              <div className="inline-flex items-center gap-3 bg-white/10 backdrop-blur-md px-5 py-3 rounded-xl border border-white/10">
                <span className="material-symbols-outlined text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
                  verified
                </span>
                <span className="text-sm font-semibold tracking-wide">7 días de prueba gratuita</span>
              </div>
            </div>

            {/* Elementos decorativos */}
            <div className="absolute -bottom-24 -right-24 w-64 h-64 bg-white/5 rounded-full blur-3xl pointer-events-none" />
            <div className="absolute top-1/2 -left-12 w-32 h-32 bg-secondary-container/20 rounded-full blur-2xl pointer-events-none" />
          </div>

          {/* Panel del formulario */}
          <div className="md:col-span-7 bg-surface-container-lowest p-10 md:p-16 flex flex-col justify-center">
            <div className="max-w-md w-full mx-auto">

              {/* Logo visible solo en móvil */}
              <div className="flex items-center gap-2.5 mb-8 md:hidden">
                <img src="/assets/img/logo-clean.svg" alt="" className="h-8 w-auto" />
                <span className="text-lg font-bold tracking-tight text-primary font-headline">OpoTime</span>
              </div>

              <header className="mb-10">
                <h1 className="font-headline text-3xl font-extrabold text-on-background mb-2">
                  Crear cuenta
                </h1>
                <p className="text-on-surface-variant">
                  Comienza tu preparación hoy mismo.
                </p>
              </header>

              <div className="mb-6">
                <GoogleSignInButton onCredential={handleGoogleCredential} text="signup_with" />
                <div className="flex items-center gap-3 mt-6">
                  <div className="flex-1 h-px bg-surface-container-highest" />
                  <span className="text-xs text-outline-variant font-medium">o con correo</span>
                  <div className="flex-1 h-px bg-surface-container-highest" />
                </div>
              </div>

              <form className="space-y-6" onSubmit={handleSubmit}>
                {/* Email */}
                <div className="space-y-1.5">
                  <label
                    htmlFor="email"
                    className="block text-sm font-semibold text-on-surface-variant ml-1"
                  >
                    Correo electrónico
                  </label>
                  <div className="relative group">
                    <input
                      id="email"
                      type="email"
                      name="email"
                      autoComplete="email"
                      placeholder="nombre@ejemplo.com"
                      required
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      className="w-full px-0 py-3 bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary transition-all duration-300 text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                    />
                  </div>
                </div>

                {/* Contraseña */}
                <div className="space-y-1.5">
                  <label
                    htmlFor="password"
                    className="block text-sm font-semibold text-on-surface-variant ml-1"
                  >
                    Contraseña
                  </label>
                  <div className="relative group">
                    <input
                      id="password"
                      type={showPassword ? 'text' : 'password'}
                      name="password"
                      autoComplete="new-password"
                      placeholder="Mínimo 8 caracteres"
                      required
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      className="w-full px-0 py-3 pr-8 bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary transition-all duration-300 text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                    />
                    <button
                      type="button"
                      onClick={() => setShowPassword(!showPassword)}
                      className="absolute right-0 top-1/2 -translate-y-1/2 text-outline hover:text-primary transition-colors"
                    >
                      <span className="material-symbols-outlined text-xl">
                        {showPassword ? 'visibility_off' : 'visibility'}
                      </span>
                    </button>
                  </div>
                </div>

                {/* Error */}
                {error && (
                  <div className="rounded-xl border border-error/20 bg-error-container px-4 py-3 text-sm text-on-error-container">
                    {error}
                  </div>
                )}

                {/* Botón principal */}
                <div className="pt-4">
                  <button
                    type="submit"
                    disabled={submitting}
                    className="signature-gradient w-full text-on-primary font-bold py-4 rounded-xl shadow-lg shadow-primary/20 hover:scale-[1.02] active:scale-[0.98] transition-all duration-200 disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none"
                  >
                    {submitting ? 'Creando cuenta...' : 'Crear mi cuenta'}
                  </button>
                </div>
              </form>

              {/* Enlace a login */}
              <footer className="mt-12 text-center">
                <p className="text-on-surface-variant text-sm font-medium">
                  ¿Ya tienes cuenta?{' '}
                  <button
                    type="button"
                    onClick={() => navigate('/login')}
                    className="text-primary font-bold hover:underline underline-offset-4 ml-1"
                  >
                    Inicia sesión
                  </button>
                </p>
              </footer>
            </div>
          </div>
        </div>
      </main>

      {/* Footer */}
      <div className="pb-8 text-center" />
    </div>
  )
}
