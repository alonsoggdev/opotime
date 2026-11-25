import { useEffect, useRef, useState } from 'react'
import type { ActiveSession } from '../store/appStore'
import { useAppStore } from '../store/appStore'
import { useTicker } from '../hooks/useTicker'
import { notificationPermission, notify, requestNotificationPermission } from '../utils/notifications'
import type { NotifyPermission } from '../utils/notifications'

interface Props {
  session: ActiveSession
  isPaused: boolean
  onFinish: () => void
  onDiscard: () => void
}

interface PomodoroPhase {
  type: 'work' | 'short_break' | 'long_break'
  label: string
  duration: number
}

const PHASES: PomodoroPhase[] = [
  { type: 'work',        label: 'Trabajo',        duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto', duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',        duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto', duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',        duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto', duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',        duration: 25 * 60 },
  { type: 'long_break',  label: 'Descanso largo', duration: 30 * 60 },
]

const CYCLE_TOTAL = PHASES.reduce((s, p) => s + p.duration, 0)

function getPomodoroPhase(elapsedSeconds: number) {
  let remaining = elapsedSeconds % CYCLE_TOTAL
  for (let i = 0; i < PHASES.length; i++) {
    if (remaining < PHASES[i].duration) {
      return { phase: PHASES[i], secondsLeft: PHASES[i].duration - remaining, phaseIndex: i }
    }
    remaining -= PHASES[i].duration
  }
  return { phase: PHASES[0], secondsLeft: PHASES[0].duration, phaseIndex: 0 }
}

// The server returns "YYYY-MM-DD HH:MM:SS" without timezone — treat it as UTC.
function toUTCMs(s: string): number {
  return new Date(s.replace(' ', 'T') + 'Z').getTime()
}

function pad(n: number) {
  return String(n).padStart(2, '0')
}

function formatElapsed(seconds: number) {
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`
}

function formatCountdown(seconds: number) {
  return `${pad(Math.floor(seconds / 60))}:${pad(seconds % 60)}`
}

const PHASE_BANNERS: Record<PomodoroPhase['type'], string> = {
  work:        '💪 ¡A trabajar!',
  short_break: '😌 Descanso corto. Respira.',
  long_break:  '🎉 ¡Ciclo completado! Descansa bien.',
}

// Texto de la notificación de navegador al empezar cada fase
const PHASE_NOTIFICATIONS: Record<PomodoroPhase['type'], { title: string; body: string }> = {
  work:        { title: '💪 Vuelta al estudio', body: 'El descanso ha terminado. Empieza un nuevo periodo de estudio.' },
  short_break: { title: '😌 Hora de descansar', body: 'Has terminado el periodo de estudio. Descanso corto de 5 minutos.' },
  long_break:  { title: '🎉 Ciclo completado', body: 'Has hecho 4 periodos de estudio. Descanso largo de 30 minutos.' },
}

export function StudyTimer({ session, isPaused, onFinish, onDiscard }: Props) {
  const now = useTicker(!isPaused)
  const [permission, setPermission] = useState<NotifyPermission>(notificationPermission)
  const prevPhaseRef  = useRef<number | null>(null)
  const bannerTimeout = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [banner, setBanner] = useState<string | null>(null)

  const { advancePomodoroOffset } = useAppStore()

  // El tiempo se calcula siempre desde la hora de inicio, así no se desfasa aunque se frene el reloj
  const elapsed = Math.max(0, Math.floor((now - toUTCMs(session.startedAt)) / 1000))

  const pomodoroElapsed = elapsed + (session.pomodoroOffset ?? 0)
  const pomodoro = session.pomodoroEnabled ? getPomodoroPhase(pomodoroElapsed) : null
  const isBreak     = pomodoro?.phase.type !== 'work'
  const isLongBreak = pomodoro?.phase.type === 'long_break'
  const workCount   = pomodoro
    ? PHASES.slice(0, pomodoro.phaseIndex + 1).filter((p) => p.type === 'work').length
    : 0

  // Phase-change banner
  useEffect(() => {
    if (!pomodoro) return
    const idx = pomodoro.phaseIndex
    if (prevPhaseRef.current !== null && prevPhaseRef.current !== idx) {
      setBanner(PHASE_BANNERS[pomodoro.phase.type])
      const n = PHASE_NOTIFICATIONS[pomodoro.phase.type]
      notify(n.title, n.body)
      if (bannerTimeout.current) clearTimeout(bannerTimeout.current)
      bannerTimeout.current = setTimeout(() => setBanner(null), 5000)
    }
    prevPhaseRef.current = idx
  }, [pomodoro?.phaseIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  function handleSkipLongBreak() {
    if (!pomodoro) return
    advancePomodoroOffset(pomodoro.secondsLeft)
  }

  return (
    <div id="study-timer" className="fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:bottom-6 md:w-72 z-40">
      <div
        className={`relative bg-surface-container-lowest rounded-2xl shadow-2xl shadow-on-surface/10 border overflow-hidden transition-colors ${
          isBreak ? 'border-tertiary/30' : 'border-outline-variant/50'
        }`}
      >
        {/* Top accent */}
        <div className={`h-1 transition-colors ${isBreak ? 'bg-tertiary' : 'signature-gradient'}`} />

        {/* Discard button */}
        <button
          type="button"
          onClick={onDiscard}
          title="Descartar sesión"
          className="absolute top-3 right-3 w-6 h-6 flex items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-high hover:text-on-surface transition-all active:scale-90"
        >
          <span className="material-symbols-outlined text-base">close</span>
        </button>

        {/* Phase-change banner */}
        {banner && (
          <div
            className={`px-4 py-2 text-xs font-semibold text-center transition-all ${
              isBreak ? 'bg-tertiary/10 text-tertiary' : 'bg-primary/10 text-primary'
            }`}
          >
            {banner}
          </div>
        )}

        <div className="p-4">
          {/* Topic info */}
          <p className="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-0.5 truncate">
            Tema {session.topicNumber}
          </p>
          <p className="text-sm font-semibold text-on-surface truncate mb-4">
            {session.topicTitle}
          </p>

          {/* Timer display */}
          <div className="text-center mb-4">
            {pomodoro ? (
              <>
                <p className={`text-xs font-black uppercase tracking-widest mb-1 ${isBreak ? 'text-tertiary' : 'text-primary'}`}>
                  {pomodoro.phase.label}
                </p>
                <span className={`text-4xl font-black font-headline tracking-tighter tabular-nums ${isBreak ? 'text-tertiary' : 'text-on-surface'}`}>
                  {formatCountdown(pomodoro.secondsLeft)}
                </span>
                <div className="flex items-center justify-center gap-1.5 mt-2">
                  {[1, 2, 3, 4].map((n) => (
                    <span
                      key={n}
                      className={`w-2 h-2 rounded-full transition-colors ${n <= workCount ? 'bg-primary' : 'bg-surface-container-highest'}`}
                    />
                  ))}
                  <span className="text-xs text-on-surface-variant ml-1">{workCount} / 4</span>
                </div>
              </>
            ) : (
              <span className="text-4xl font-black font-headline tracking-tighter tabular-nums text-on-surface">
                {formatElapsed(elapsed)}
              </span>
            )}
          </div>

          {pomodoro && (permission === 'default' || permission === 'denied') && (
            <div className="mb-3 rounded-lg bg-surface-container px-3 py-2 text-xs text-on-surface-variant flex items-center gap-2">
              <span className="material-symbols-outlined text-base shrink-0">notifications_off</span>
              {permission === 'default' ? (
                <button
                  type="button"
                  className="text-left text-primary font-semibold hover:underline underline-offset-2"
                  onClick={() => { void requestNotificationPermission().then(setPermission) }}
                >
                  Activa los avisos de cambio de fase
                </button>
              ) : (
                <span>Avisos bloqueados: permítelos en los ajustes del sitio del navegador.</span>
              )}
            </div>
          )}

          {/* Buttons */}
          <div className="space-y-2">
            {isLongBreak && (
              <button
                type="button"
                onClick={handleSkipLongBreak}
                className="w-full py-2 rounded-xl font-bold text-sm border-2 border-tertiary text-tertiary hover:bg-tertiary/5 transition-all active:scale-95 flex items-center justify-center gap-1.5"
              >
                <span className="material-symbols-outlined text-base">skip_next</span>
                Saltar descanso
              </button>
            )}
            <button
              type="button"
              onClick={onFinish}
              className="w-full py-2.5 rounded-xl font-bold text-sm border-2 border-primary text-primary hover:bg-primary/5 transition-all active:scale-95 flex items-center justify-center gap-1.5"
            >
              <span className="material-symbols-outlined text-base">stop_circle</span>
              Terminar estudio
            </button>
          </div>
        </div>
      </div>
    </div>
  )
}
