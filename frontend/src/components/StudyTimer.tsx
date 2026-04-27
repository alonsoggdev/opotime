import { useEffect, useRef, useState } from 'react'
import type { ActiveSession } from '../store/appStore'

interface Props {
  session: ActiveSession
  isPaused: boolean
  onFinish: () => void
}

interface PomodoroPhase {
  type: 'work' | 'short_break' | 'long_break'
  label: string
  duration: number
}

const PHASES: PomodoroPhase[] = [
  { type: 'work',        label: 'Trabajo',         duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto',  duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',         duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto',  duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',         duration: 25 * 60 },
  { type: 'short_break', label: 'Descanso corto',  duration:  5 * 60 },
  { type: 'work',        label: 'Trabajo',         duration: 25 * 60 },
  { type: 'long_break',  label: 'Descanso largo',  duration: 15 * 60 },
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
  const m = Math.floor(seconds / 60)
  const s = seconds % 60
  return `${pad(m)}:${pad(s)}`
}

export function StudyTimer({ session, isPaused, onFinish }: Props) {
  const [elapsed, setElapsed] = useState(() =>
    Math.floor((Date.now() - new Date(session.startedAt).getTime()) / 1000),
  )
  const intervalRef = useRef<ReturnType<typeof setInterval> | null>(null)

  useEffect(() => {
    if (isPaused) {
      if (intervalRef.current) clearInterval(intervalRef.current)
      return
    }

    intervalRef.current = setInterval(() => {
      setElapsed(Math.floor((Date.now() - new Date(session.startedAt).getTime()) / 1000))
    }, 1000)

    return () => {
      if (intervalRef.current) clearInterval(intervalRef.current)
    }
  }, [isPaused, session.startedAt])

  const pomodoro = session.pomodoroEnabled
    ? getPomodoroPhase(elapsed)
    : null

  const isBreak   = pomodoro && pomodoro.phase.type !== 'work'
  const workCount = pomodoro
    ? PHASES.slice(0, pomodoro.phaseIndex + 1).filter((p) => p.type === 'work').length
    : 0

  return (
    <div className="fixed bottom-6 right-6 z-40">
      <div
        className={`bg-surface-container-lowest rounded-2xl shadow-2xl shadow-on-surface/10 border overflow-hidden w-72 transition-colors ${
          isBreak ? 'border-tertiary/30' : 'border-outline-variant/50'
        }`}
      >
        {/* Top accent bar */}
        <div
          className={`h-1 transition-colors ${
            isBreak ? 'bg-tertiary' : 'signature-gradient'
          }`}
        />

        <div className="p-4">
          {/* Topic */}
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
                <div
                  className={`flex items-center justify-center gap-1.5 mb-1 ${
                    isBreak ? 'text-tertiary' : 'text-primary'
                  }`}
                >
                  <span className="text-xs font-black uppercase tracking-widest">
                    {pomodoro.phase.label}
                  </span>
                </div>
                <span
                  className={`text-4xl font-black font-headline tracking-tighter tabular-nums ${
                    isBreak ? 'text-tertiary' : 'text-on-surface'
                  }`}
                >
                  {formatCountdown(pomodoro.secondsLeft)}
                </span>
                {/* Cycle dots */}
                <div className="flex items-center justify-center gap-1.5 mt-2">
                  {[1, 2, 3, 4].map((n) => (
                    <span
                      key={n}
                      className={`w-2 h-2 rounded-full transition-colors ${
                        n <= workCount ? 'bg-primary' : 'bg-surface-container-highest'
                      }`}
                    />
                  ))}
                  <span className="text-xs text-on-surface-variant ml-1">
                    {workCount} / 4
                  </span>
                </div>
              </>
            ) : (
              <span className="text-4xl font-black font-headline tracking-tighter tabular-nums text-on-surface">
                {formatElapsed(elapsed)}
              </span>
            )}
          </div>

          {/* Finish button */}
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
  )
}
