import { useCallback, useEffect, useRef, useState } from 'react'
import { useAppStore } from '../store/appStore'
import type { ActiveSession } from '../store/appStore'
import { useTicker } from './useTicker'
import { notify } from '../utils/notifications'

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

// Trabajo mínimo de un periodo para adelantar su descanso: evita encadenar descansos con tareas muy cortas
const MIN_WORK_FOR_BREAK = 5 * 60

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

export function formatElapsed(seconds: number) {
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`
}

export function formatCountdown(seconds: number) {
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

// Reloj de la sesión en curso: tiempo transcurrido y, con pomodoro, la fase actual y sus avisos
export function useSessionClock(session: ActiveSession, isPaused: boolean) {
  const now = useTicker(!isPaused)
  const prevPhaseRef  = useRef<number | null>(null)
  const bannerTimeout = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [banner, setBanner] = useState<string | null>(null)
  // Cambio de fase que se está mostrando en grande (el número distingue uno de otro)
  const [spotlight, setSpotlight] = useState<number | null>(null)
  const closeSpotlight = useCallback(() => setSpotlight(null), [])
  const { advancePomodoroOffset } = useAppStore()

  // El tiempo se calcula siempre desde la hora de inicio, así no se desfasa aunque se frene el reloj
  const elapsed = Math.max(0, Math.floor((now - toUTCMs(session.startedAt)) / 1000))

  const pomodoroElapsed = elapsed + (session.pomodoroOffset ?? 0)
  const pomodoro = session.pomodoroEnabled ? getPomodoroPhase(pomodoroElapsed) : null
  const isBreak     = pomodoro !== null && pomodoro.phase.type !== 'work'
  const isLongBreak = pomodoro?.phase.type === 'long_break'
  const workCount   = pomodoro
    ? PHASES.slice(0, pomodoro.phaseIndex + 1).filter((p) => p.type === 'work').length
    : 0

  const phaseMessage = pomodoro ? PHASE_BANNERS[pomodoro.phase.type] : null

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
    const changed = prevPhaseRef.current !== null && prevPhaseRef.current !== idx
    prevPhaseRef.current = idx
    if (!changed) return
    const show = () => setSpotlight((n) => (n ?? 0) + 1)
    if (!document.hidden) {
      show()
      return
    }
    // Con la pestaña oculta no se vería: se enseña al volver
    document.addEventListener('visibilitychange', show, { once: true })
    return () => document.removeEventListener('visibilitychange', show)
  }, [pomodoro?.phaseIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  function skipBreak() {
    if (pomodoro) advancePomodoroOffset(pomodoro.secondsLeft)
  }

  // Empieza ya el descanso, sin esperar a que acabe el periodo de trabajo
  function startBreak() {
    if (pomodoro && !isBreak && pomodoro.phase.duration - pomodoro.secondsLeft >= MIN_WORK_FOR_BREAK) {
      advancePomodoroOffset(pomodoro.secondsLeft)
    }
  }

  return { elapsed, pomodoro, isBreak, isLongBreak, workCount, banner, phaseMessage, spotlight, closeSpotlight, skipBreak, startBreak }
}

export type SessionClock = ReturnType<typeof useSessionClock>
