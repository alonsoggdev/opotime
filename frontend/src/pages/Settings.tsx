import { useState } from 'react'
import { useAuth } from '../context/AuthContext'
import { changePassword, resetAllData } from '../services/profile'
import { ApiError } from '../services/api'

export function Settings() {
  const { user } = useAuth()
  const isGoogleUser = user?.provider === 'google'

  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [confirmPassword, setConfirmPassword] = useState('')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [success, setSuccess] = useState(false)

  const [showResetModal, setShowResetModal] = useState(false)
  const [resetLoading, setResetLoading] = useState(false)
  const [resetError, setResetError] = useState<string | null>(null)

  async function handleResetData() {
    setResetLoading(true)
    setResetError(null)
    try {
      await resetAllData()
      setShowResetModal(false)
      window.location.href = '/dashboard'
    } catch (err) {
      setResetError(err instanceof ApiError ? err.message : 'Error al borrar los datos.')
    } finally {
      setResetLoading(false)
    }
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    setSuccess(false)

    if (newPassword !== confirmPassword) {
      setError('Las contraseñas nuevas no coinciden.')
      return
    }

    if (newPassword.length < 8) {
      setError('La nueva contraseña debe tener al menos 8 caracteres.')
      return
    }

    setLoading(true)
    try {
      await changePassword(currentPassword, newPassword)
      setSuccess(true)
      setCurrentPassword('')
      setNewPassword('')
      setConfirmPassword('')
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Error al cambiar la contraseña.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="max-w-xl mx-auto px-4 py-8">
      <h1 className="font-headline font-bold text-2xl text-on-surface mb-1">Ajustes</h1>
      <p className="text-sm text-on-surface-variant mb-8">Gestiona tu cuenta</p>

      {/* Account info */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mb-6">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-3">Cuenta</h2>
        <div className="flex items-center gap-3">
          <div className="w-10 h-10 rounded-full bg-secondary-container text-on-secondary-container flex items-center justify-center font-bold text-base shrink-0">
            {user?.email?.charAt(0).toUpperCase()}
          </div>
          <div>
            <p className="text-sm font-medium text-on-surface">{user?.email}</p>
            <p className="text-xs text-on-surface-variant mt-0.5 capitalize">
              {user?.provider === 'google' ? 'Cuenta Google' : 'Cuenta con email'}
            </p>
          </div>
        </div>
      </div>

      {/* Password section */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-4">Contraseña</h2>

        {isGoogleUser ? (
          <div className="flex items-start gap-3 text-sm text-on-surface-variant bg-surface-container rounded-xl p-4">
            <span className="material-symbols-outlined text-xl shrink-0 mt-0.5">info</span>
            <p>Has iniciado sesión con Google. La contraseña se gestiona desde tu cuenta de Google.</p>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="space-y-4">
            {error && (
              <div className="flex items-center gap-2 text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">
                <span className="material-symbols-outlined text-base shrink-0">error</span>
                {error}
              </div>
            )}
            {success && (
              <div className="flex items-center gap-2 text-sm bg-surface-container border border-outline-variant/50 rounded-xl px-4 py-3">
                <span className="material-symbols-outlined text-base text-primary shrink-0">check_circle</span>
                Contraseña actualizada correctamente.
              </div>
            )}

            <div>
              <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">
                Contraseña actual
              </label>
              <input
                type="password"
                value={currentPassword}
                onChange={e => setCurrentPassword(e.target.value)}
                required
                autoComplete="current-password"
                className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
                placeholder="••••••••"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">
                Nueva contraseña
              </label>
              <input
                type="password"
                value={newPassword}
                onChange={e => setNewPassword(e.target.value)}
                required
                autoComplete="new-password"
                minLength={8}
                className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
                placeholder="Mínimo 8 caracteres"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">
                Confirmar nueva contraseña
              </label>
              <input
                type="password"
                value={confirmPassword}
                onChange={e => setConfirmPassword(e.target.value)}
                required
                autoComplete="new-password"
                className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
                placeholder="••••••••"
              />
            </div>

            <button
              type="submit"
              disabled={loading}
              className="w-full bg-primary text-on-primary font-semibold text-sm py-2.5 rounded-xl hover:bg-primary/90 active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {loading ? 'Guardando…' : 'Cambiar contraseña'}
            </button>
          </form>
        )}
      </div>
      {/* Borrar datos */}
      <div className="bg-surface-container-lowest border border-error/30 rounded-2xl p-5 mt-6">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-1">Borrar datos</h2>
        <p className="text-xs text-on-surface-variant mb-4">
          Elimina todos tus temas, progreso, sesiones de estudio, repasos y simulacros para empezar de cero.
        </p>
        <button
          type="button"
          onClick={() => setShowResetModal(true)}
          className="flex items-center gap-2 bg-error/10 text-error border border-error/30 font-semibold text-sm px-4 py-2.5 rounded-xl hover:bg-error/20 active:scale-[.98] transition-all"
        >
          <span className="material-symbols-outlined text-base">delete_forever</span>
          Borrar todos mis datos
        </button>
      </div>

      {showResetModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
          <div className="bg-surface rounded-2xl shadow-xl w-full max-w-sm p-6">
            <div className="flex items-center gap-3 mb-4">
              <div className="w-10 h-10 rounded-full bg-error/15 flex items-center justify-center shrink-0">
                <span className="material-symbols-outlined text-error text-xl">warning</span>
              </div>
              <h2 className="font-headline font-bold text-lg text-on-surface">¿Borrar todos los datos?</h2>
            </div>
            <p className="text-sm text-on-surface-variant mb-2">
              Esta acción eliminará permanentemente:
            </p>
            <ul className="text-sm text-on-surface-variant mb-4 space-y-1 pl-4 list-disc">
              <li>Todos tus temas y su progreso</li>
              <li>Todas las sesiones de estudio</li>
              <li>Todos los repasos registrados</li>
              <li>Todos los simulacros realizados</li>
              <li>Tu configuración de oposición</li>
            </ul>
            <p className="text-sm font-semibold text-error mb-5">Esta acción no se puede deshacer.</p>

            {resetError && (
              <div className="flex items-center gap-2 text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3 mb-4">
                <span className="material-symbols-outlined text-base shrink-0">error</span>
                {resetError}
              </div>
            )}

            <div className="flex gap-3">
              <button
                type="button"
                onClick={() => { setShowResetModal(false); setResetError(null) }}
                disabled={resetLoading}
                className="flex-1 bg-surface-container text-on-surface font-semibold text-sm py-2.5 rounded-xl hover:bg-surface-container-high active:scale-[.98] transition-all disabled:opacity-50"
              >
                Cancelar
              </button>
              <button
                type="button"
                onClick={handleResetData}
                disabled={resetLoading}
                className="flex-1 bg-error text-on-error font-semibold text-sm py-2.5 rounded-xl hover:bg-error/90 active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {resetLoading ? 'Borrando…' : 'Sí, borrar todo'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
