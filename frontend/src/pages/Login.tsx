import { useState } from 'react'
import type { FormEvent } from 'react'
import { GoogleSignInButton } from '../components/GoogleSignInButton'
import { useAuth } from '../context/auth'
import { navigate } from '../navigation'
import { assetUrl, withBase } from '../basePath'

export function Login() {
  const { login, loginWithGoogle } = useAuth()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [remember, setRemember] = useState(false)
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSubmitting(true)
    setError('')

    try {
      await login({ email, password, remember })
      navigate('/dashboard')
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'No se pudo iniciar sesión')
    } finally {
      setSubmitting(false)
    }
  }

  async function handleGoogleCredential(credential: string) {
    setError('')
    try {
      await loginWithGoogle(credential, remember)
      navigate('/dashboard')
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'No se pudo iniciar sesión con Google')
    }
  }

  return (
    <div className="bg-surface text-on-surface min-h-screen flex flex-col">
      <main className="flex-grow flex items-center justify-center p-6 sm:p-12">
        <div className="w-full max-w-5xl grid grid-cols-1 md:grid-cols-2 bg-surface-container-lowest rounded-xl editorial-shadow overflow-hidden">

          {/* Panel de marca — oculto en móvil */}
          <div className="hidden md:flex flex-col justify-between p-12 bg-surface-container-low relative overflow-hidden">
            <div className="z-10">
              <div className="flex items-center gap-2.5 mb-12">
                <img src={assetUrl('assets/img/logo-clean.svg')} alt="" className="h-9 w-auto dark:invert dark:hue-rotate-180" />
                <span className="text-xl font-bold tracking-tight text-primary font-headline">OpoTime</span>
              </div>
              <h1 className="font-headline text-4xl font-extrabold text-on-surface leading-tight tracking-tight mb-6">
                El entorno de estudio <br />
                <span className="text-primary">evolucionado.</span>
              </h1>
              <p className="text-on-surface-variant text-lg leading-relaxed max-w-sm">
                Organiza tu preparación, controla tus repasos y mide tu progreso real hacia la plaza.
              </p>
            </div>

            {/* Elemento decorativo */}
            <div className="absolute bottom-0 right-0 w-64 h-64 opacity-10 pointer-events-none">
              <svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
                <path
                  d="M44.7,-76.4C58.1,-69.2,69.5,-57.4,77.5,-43.8C85.5,-30.2,90.1,-15.1,88.9,-0.7C87.7,13.7,80.7,27.4,71.7,39.6C62.7,51.8,51.7,62.5,38.9,70.1C26.1,77.7,13,82.2,-0.7,83.4C-14.4,84.6,-28.8,82.5,-41.8,75.2C-54.8,67.9,-66.4,55.4,-74.1,41.4C-81.8,27.4,-85.6,11.9,-84.1,-3.1C-82.6,-18.1,-75.8,-32.6,-66.2,-44.6C-56.6,-56.6,-44.2,-66.1,-30.9,-73.4C-17.6,-80.7,-3.3,-85.8,11.5,-83.8C26.3,-81.8,31.3,-83.6,44.7,-76.4Z"
                  fill="#4648d4"
                  transform="translate(100 100)"
                />
              </svg>
            </div>

            <div className="z-10">
              <p className="text-sm text-on-surface-variant font-medium">
                Tu preparación, por fin organizada.
              </p>
            </div>
          </div>

          {/* Panel del formulario */}
          <div className="p-8 sm:p-16 flex flex-col justify-center">
            {/* Logo visible solo en móvil */}
            <div className="flex items-center gap-2.5 mb-8 md:hidden">
              <img src={assetUrl('assets/img/logo-clean.svg')} alt="" className="h-8 w-auto dark:invert dark:hue-rotate-180" />
              <span className="text-lg font-bold tracking-tight text-primary font-headline">OpoTime</span>
            </div>

            <div className="mb-10">
              <h2 className="font-headline text-2xl font-bold text-on-surface mb-2">
                Bienvenido de nuevo
              </h2>
              <p className="text-on-surface-variant">
                Accede a tu espacio de trabajo personalizado.
              </p>
            </div>

            <div className="mb-6">
              <GoogleSignInButton onCredential={handleGoogleCredential} text="signin_with" />
              <div className="flex items-center gap-3 mt-6">
                <div className="flex-1 h-px bg-surface-container-highest" />
                <span className="text-xs text-outline-variant font-medium">o con correo</span>
                <div className="flex-1 h-px bg-surface-container-highest" />
              </div>
            </div>

            <form className="space-y-6" onSubmit={handleSubmit}>
              {/* Email */}
              <div className="group">
                <label
                  htmlFor="email"
                  className="block text-sm font-semibold text-on-surface-variant mb-1.5 transition-colors group-focus-within:text-primary"
                >
                  Correo electrónico
                </label>
                <div className="relative">
                  <span className="material-symbols-outlined absolute left-0 top-1/2 -translate-y-1/2 text-outline-variant group-focus-within:text-primary text-xl transition-colors">
                    mail
                  </span>
                  <input
                    id="email"
                    type="email"
                    name="email"
                    autoComplete="email"
                    placeholder="ejemplo@correo.com"
                    required
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pl-8 pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                  />
                </div>
              </div>

              {/* Contraseña */}
              <div className="group">
                <label
                  htmlFor="password"
                  className="block text-sm font-semibold text-on-surface-variant mb-1.5 transition-colors group-focus-within:text-primary"
                >
                  Contraseña
                </label>
                <div className="relative">
                  <span className="material-symbols-outlined absolute left-0 top-1/2 -translate-y-1/2 text-outline-variant group-focus-within:text-primary text-xl transition-colors">
                    lock
                  </span>
                  <input
                    id="password"
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    autoComplete="current-password"
                    placeholder="••••••••"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pl-8 pr-8 pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    className="absolute right-0 top-1/2 -translate-y-1/2 text-outline-variant hover:text-on-surface-variant transition-colors"
                  >
                    <span className="material-symbols-outlined text-xl">
                      {showPassword ? 'visibility_off' : 'visibility'}
                    </span>
                  </button>
                </div>
              </div>

              {/* Recordarme */}
              <label className="flex items-center gap-2.5 text-sm text-on-surface-variant font-medium cursor-pointer select-none">
                <input
                  type="checkbox"
                  name="remember"
                  checked={remember}
                  onChange={(e) => setRemember(e.target.checked)}
                  className="h-4 w-4 rounded accent-primary cursor-pointer"
                />
                Recordarme
              </label>

              {/* Error */}
              {error && (
                <div className="rounded-xl border border-error/20 bg-error-container px-4 py-3 text-sm text-on-error-container">
                  {error}
                </div>
              )}

              {/* Botón principal */}
              <button
                type="submit"
                disabled={submitting}
                className="signature-gradient w-full py-4 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] editorial-shadow disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none"
              >
                {submitting ? 'Iniciando sesión...' : 'Iniciar sesión'}
              </button>
            </form>

            {/* Enlace a registro */}
            <div className="mt-10 text-center">
              <p className="text-on-surface-variant text-sm font-medium">
                ¿No tienes cuenta?{' '}
                <button
                  type="button"
                  onClick={() => navigate('/register')}
                  className="text-primary font-bold hover:underline underline-offset-4 ml-1"
                >
                  Regístrate
                </button>
              </p>
              <a href={withBase('/demo')} className="inline-block mt-3 text-sm text-primary font-bold hover:underline underline-offset-4">
                Probar la demo sin cuenta
              </a>
            </div>
          </div>
        </div>
      </main>

      {/* Footer */}
      <div className="pb-8" />
    </div>
  )
}
