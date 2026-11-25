import { withBase } from '../basePath'
import { useState } from 'react'
import { useAuth } from '../context/AuthContext'
import { changePassword, resetAllData } from '../services/profile'
import { usePreferences, useUpdatePreference } from '../hooks/usePreferences'
import { useTopics } from '../hooks/useTopics'
import { useExams } from '../hooks/useExams'
import { sortedPlanTopics } from '../utils/planUtils'
import { ApiError } from '../services/api'
import { OppySettings } from '../components/OppySettings'

const QUICK_GOAL_OPTIONS = [1, 2, 3, 5, 8, 10]

export function Settings() {
  const { user } = useAuth()
  const isGoogleUser = user?.provider === 'google'
  const { data: prefs } = usePreferences()
  const { mutate: updatePref } = useUpdatePreference()
  const { data: topicsData } = useTopics()
  const { data: examsData } = useExams()
  const studyByBlocks = prefs?.study_by_blocks === '1'
  // La opción de modo de estudio solo se muestra si el usuario tiene algún bloque asignado
  const hasBlocks = topicsData?.topics.some((t) => t.category !== null) ?? false
  // Si tiene bloques pero algunos temas no tienen, esos se tratan como "Bloque por defecto"
  const hasMixedBlocks = hasBlocks && topicsData!.topics.some((t) => t.category === null)

  // Recálculo del plan al cambiar modo
  const [pendingMode, setPendingMode] = useState<'0' | '1' | null>(null)

  function handleModeClick(value: '0' | '1') {
    if (prefs?.study_by_blocks === value) return
    setPendingMode(value)
  }

  function applyModeChange(recalculate: boolean) {
    if (!pendingMode) return
    const newMode = pendingMode
    setPendingMode(null)
    updatePref({ key: 'study_by_blocks', value: newMode }, {
      onSuccess: () => {
        if (!recalculate || !topicsData) return
        const today = new Date().toISOString().slice(0, 10)
        // Solo recalcular si el plan es de hoy
        if (prefs?.daily_plan_date !== today) return
        const goal = parseInt(prefs?.daily_topics_goal ?? '3', 10) || 3
        const newIds = sortedPlanTopics(topicsData.topics, goal, newMode === '1', examsData?.exams).map((t) => t.topic_id)
        updatePref({ key: 'daily_plan_ids', value: JSON.stringify(newIds) })
      },
    })
  }

  const emailDigestEnabled = prefs?.email_daily_digest !== '0'
  const dailyGoal = parseInt(prefs?.daily_topics_goal ?? '3', 10) || 3
  const [customGoal, setCustomGoal] = useState('')

  function applyDailyGoal(goal: number) {
    if (!goal || goal < 1) return
    updatePref({ key: 'daily_topics_goal', value: String(goal) }, {
      onSuccess: () => {
        if (!topicsData) return
        const today = new Date().toISOString().slice(0, 10)
        // Solo recalcular si el plan es de hoy
        if (prefs?.daily_plan_date !== today) return
        const newIds = sortedPlanTopics(topicsData.topics, goal, studyByBlocks, examsData?.exams).map((t) => t.topic_id)
        updatePref({ key: 'daily_plan_ids', value: JSON.stringify(newIds) })
      },
    })
    setCustomGoal('')
  }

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
      window.location.href = withBase('/dashboard')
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
      {/* Temas por día */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mt-6">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-1">Temas por día</h2>
        <p className="text-xs text-on-surface-variant mb-4">
          Cada día se te preparará automáticamente un plan con este número de temas, sin tener que elegirlo a diario.
          Podrás añadir o quitar temas puntualmente desde el panel principal.
        </p>
        <div className="grid grid-cols-3 gap-2 mb-3">
          {QUICK_GOAL_OPTIONS.map((n) => (
            <button
              key={n}
              type="button"
              onClick={() => applyDailyGoal(n)}
              className={`py-3 rounded-xl text-lg font-black font-headline transition-all active:scale-95 ${
                dailyGoal === n
                  ? 'signature-gradient text-on-primary shadow-lg shadow-primary/20'
                  : 'bg-surface-container text-on-surface hover:bg-surface-container-high'
              }`}
            >
              {n}
            </button>
          ))}
        </div>
        <div className="flex items-center gap-2">
          <input
            type="number"
            min={1}
            max={99}
            placeholder="Personalizado"
            value={customGoal}
            onChange={(e) => setCustomGoal(e.target.value)}
            className="flex-1 bg-surface border border-outline-variant rounded-xl px-4 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
          />
          <button
            type="button"
            disabled={!customGoal.trim() || parseInt(customGoal, 10) < 1}
            onClick={() => applyDailyGoal(parseInt(customGoal, 10))}
            className="bg-surface-container text-on-surface font-semibold text-sm px-4 py-2 rounded-xl hover:bg-surface-container-high active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed"
          >
            Aplicar
          </button>
        </div>
        <p className="text-xs text-on-surface-variant mt-3">
          Activo ahora: <strong>{dailyGoal} {dailyGoal === 1 ? 'tema' : 'temas'}/día</strong>
        </p>
      </div>

      {/* Email diario */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mt-6">
        <div className="flex items-center gap-4">
          <div className="flex-1 min-w-0">
            <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-1">Email diario</h2>
            <p className="text-xs text-on-surface-variant">
              Recibe cada día un resumen con tu plan, el estado de tu prueba/suscripción y tu racha de estudio.
            </p>
          </div>
          <button
            type="button"
            role="switch"
            aria-checked={emailDigestEnabled}
            onClick={() => updatePref({ key: 'email_daily_digest', value: emailDigestEnabled ? '0' : '1' })}
            className={`relative shrink-0 w-12 h-7 rounded-full transition-colors ${
              emailDigestEnabled ? 'bg-primary' : 'bg-surface-container-highest'
            }`}
          >
            <span
              className={`absolute top-1 left-1 w-5 h-5 rounded-full bg-surface-container-lowest shadow transition-transform ${
                emailDigestEnabled ? 'translate-x-5' : ''
              }`}
            />
          </button>
        </div>
      </div>

      {/* Método de estudio — solo visible si hay bloques definidos */}
      {hasBlocks && (
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mt-6">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-1">Método de estudio</h2>
        <p className="text-xs text-on-surface-variant mb-4">
          Ambos modos usan el algoritmo inteligente de repaso. La diferencia es si priorizas bloques completos o la urgencia global del temario.
        </p>
        {hasMixedBlocks && (
          <div className="flex items-start gap-2 px-3 py-2.5 rounded-xl bg-surface-container-low mb-4 text-xs text-on-surface-variant">
            <span className="material-symbols-outlined text-base text-outline-variant shrink-0 mt-px">info</span>
            Algunos de tus temas no tienen bloque asignado. En el modo bloques se agruparán automáticamente como <strong>Bloque por defecto</strong>.
          </div>
        )}
        <div className="space-y-3">
          {([
            {
              value: '1' as const,
              label: 'Modo bloques',
              desc: 'Prioriza completar un bloque antes de pasar al siguiente. Dentro de cada bloque elige los temas más urgentes.',
              icon: 'layers',
            },
            {
              value: '0' as const,
              label: 'Modo inteligente',
              desc: 'Elige cada día los temas más urgentes de todo el temario sin tener en cuenta los bloques.',
              icon: 'psychology',
            },
          ]).map((opt) => {
            const isActive = prefs?.study_by_blocks === opt.value || (!prefs?.study_by_blocks && opt.value === '0')
            return (
              <button
                key={opt.value}
                type="button"
                onClick={() => handleModeClick(opt.value)}
                className={`w-full flex items-center gap-4 px-4 py-3.5 rounded-xl border-2 text-left transition-all ${
                  isActive ? 'border-primary bg-primary/5' : 'border-outline-variant hover:border-primary/40'
                }`}
              >
                <span
                  className={`material-symbols-outlined text-xl shrink-0 ${isActive ? 'text-primary' : 'text-on-surface-variant'}`}
                  style={{ fontVariationSettings: "'FILL' 1" }}
                >
                  {opt.icon}
                </span>
                <div className="flex-1 min-w-0">
                  <p className="text-sm font-semibold text-on-surface">{opt.label}</p>
                  <p className="text-xs text-on-surface-variant">{opt.desc}</p>
                </div>
                {isActive && (
                  <span className="material-symbols-outlined text-primary text-xl shrink-0">check_circle</span>
                )}
              </button>
            )
          })}
        </div>
        <p className="text-xs text-on-surface-variant mt-3">
          Activo ahora: <strong>{studyByBlocks ? 'Modo bloques' : 'Modo inteligente'}</strong>
        </p>
      </div>
      )} {/* fin hasBlocks */}

      {/* Modal: recalcular plan del día */}
      {pendingMode !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
          <div className="bg-surface rounded-2xl shadow-xl w-full max-w-sm p-6">
            <div className="flex items-center gap-3 mb-4">
              <div className="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center shrink-0">
                <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
                  {pendingMode === '1' ? 'layers' : 'psychology'}
                </span>
              </div>
              <div>
                <h2 className="font-headline font-bold text-base text-on-surface">
                  Cambiar a {pendingMode === '1' ? 'Modo bloques' : 'Modo inteligente'}
                </h2>
                <p className="text-xs text-on-surface-variant mt-0.5">
                  {pendingMode === '1'
                    ? 'Los temas se organizarán priorizando bloques completos.'
                    : 'Los temas se organizarán por urgencia global del temario.'}
                </p>
              </div>
            </div>

            {prefs?.daily_plan_date === new Date().toISOString().slice(0, 10) && (
              <div className="bg-surface-container-low rounded-xl px-4 py-3 mb-5 text-sm text-on-surface-variant">
                Ya tienes un plan para hoy. ¿Quieres recalcularlo con el nuevo modo?
              </div>
            )}

            <div className="flex flex-col gap-2">
              {prefs?.daily_plan_date === new Date().toISOString().slice(0, 10) && (
                <button
                  type="button"
                  onClick={() => applyModeChange(true)}
                  className="w-full signature-gradient text-on-primary font-semibold text-sm py-2.5 rounded-xl hover:scale-[1.01] active:scale-[.98] transition-all flex items-center justify-center gap-2"
                >
                  <span className="material-symbols-outlined text-base">refresh</span>
                  Sí, aplicar y recalcular el plan de hoy
                </button>
              )}
              <button
                type="button"
                onClick={() => applyModeChange(false)}
                className="w-full bg-surface-container text-on-surface font-semibold text-sm py-2.5 rounded-xl hover:bg-surface-container-high active:scale-[.98] transition-all"
              >
                {prefs?.daily_plan_date === new Date().toISOString().slice(0, 10)
                  ? 'Solo cambiar el modo (mantener plan de hoy)'
                  : 'Cambiar modo'}
              </button>
              <button
                type="button"
                onClick={() => setPendingMode(null)}
                className="w-full text-on-surface-variant text-sm py-2 rounded-xl hover:bg-surface-container-low active:scale-[.98] transition-all"
              >
                Cancelar
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Oppy y asistentes de IA */}
      <div className="mt-6">
        <OppySettings />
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
