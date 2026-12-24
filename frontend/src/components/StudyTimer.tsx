import { useRef } from 'react'
import type { TopicStudySession } from '../store/appStore'
import { useSessionClock } from '../hooks/useSessionClock'
import { SessionClock } from './SessionClock'
import { PhaseSpotlight } from './PhaseSpotlight'

interface Props {
  session: TopicStudySession
  isPaused: boolean
  // Al terminar se hace el test del tema, que le pone la nota
  hasTest: boolean
  isFinishing: boolean
  error: Error | null
  onFinish: () => void
  onDiscard: () => void
}

export function StudyTimer({ session, isPaused, hasTest, isFinishing, error, onFinish, onDiscard }: Props) {
  const clock = useSessionClock(session, isPaused)
  const panelRef = useRef<HTMLDivElement>(null)
  const { isBreak, isLongBreak, banner, skipBreak } = clock

  return (
    <>
      <div ref={panelRef} id="study-timer" className="fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:bottom-6 md:w-72 z-40">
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

            <SessionClock clock={clock} />

            {/* Buttons */}
            <div className="space-y-2">
              {isLongBreak && (
                <button
                  type="button"
                  onClick={skipBreak}
                  className="w-full py-2 rounded-xl font-bold text-sm border-2 border-tertiary text-tertiary hover:bg-tertiary/5 transition-all active:scale-95 flex items-center justify-center gap-1.5"
                >
                  <span className="material-symbols-outlined text-base">skip_next</span>
                  Saltar descanso
                </button>
              )}
              <button
                type="button"
                onClick={onFinish}
                disabled={isFinishing}
                className="w-full py-2.5 rounded-xl font-bold text-sm border-2 border-primary text-primary hover:bg-primary/5 transition-all active:scale-95 disabled:opacity-60 flex items-center justify-center gap-1.5"
              >
                <span className="material-symbols-outlined text-base">stop_circle</span>
                {isFinishing ? 'Preparando…' : hasTest ? 'Terminar y hacer el test' : 'Terminar estudio'}
              </button>
              {error && <p role="alert" className="text-xs text-error">{error.message}</p>}
            </div>
          </div>
        </div>
      </div>
      {clock.spotlight !== null && <PhaseSpotlight key={clock.spotlight} clock={clock} panelRef={panelRef} />}
    </>
  )
}
