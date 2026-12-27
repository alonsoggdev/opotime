import { useState } from 'react'
import type { ReactNode, RefObject } from 'react'
import type { SessionClock as Clock } from '../hooks/useSessionClock'
import { formatCountdown, formatElapsed } from '../hooks/useSessionClock'
import { usePathname } from '../navigation'
import { SessionClock } from './SessionClock'

// Pantallas donde se trabaja: el temporizador empieza plegado para no tapar el test ni los apuntes
const WORK_PATHS = ['/tests', '/notes', '/practica']

export const timerButton = 'w-full py-2 rounded-xl font-bold text-sm border-2 transition-all active:scale-95 disabled:opacity-60'

interface Props {
  panelRef: RefObject<HTMLDivElement | null>
  clock: Clock
  label: string
  heading: string
  // Se añade al encabezado con el panel desplegado (p. ej. los minutos previstos)
  headingDetail?: string
  title: string
  // Botón principal, también visible con el panel plegado
  action: { label: string; run: () => void } | null
  busy: boolean
  error: Error | null
  onDiscard: () => void
  // Hay algo que preguntar: empieza desplegado también en las pantallas de trabajo
  asking?: boolean
  // Lo que se está haciendo: al cambiar, se olvida si se había plegado o desplegado a mano
  context?: string
  // Resto de botones, solo con el panel desplegado
  children?: ReactNode
}

// Panel flotante de una sesión con varias tareas: el reloj y lo que se está haciendo, plegable en una línea
export function TimerPanel({ panelRef, clock, label, heading, headingDetail = '', title, action, busy, error, onDiscard, asking = false, context = '', children }: Props) {
  const pathname = usePathname()
  // Plegado elegido a mano: vale hasta cambiar de pantalla o de tarea
  const [folding, setFolding] = useState<{ path: string; context: string; compact: boolean } | null>(null)
  const compact = folding?.path === pathname && folding.context === context ? folding.compact : !asking && WORK_PATHS.includes(pathname)
  const { elapsed, pomodoro, isBreak, banner, skipBreak } = clock

  const actionButton = action && (
    <button
      type="button"
      onClick={action.run}
      disabled={busy}
      className={`signature-gradient text-on-primary font-bold rounded-xl transition-all active:scale-95 disabled:opacity-60 ${compact ? 'px-3 py-2 text-xs shrink-0' : 'w-full py-2.5 text-sm'}`}
    >
      {action.label}
    </button>
  )

  return (
    <div ref={panelRef} id="study-timer" role="region" aria-label={label} className={`fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:bottom-6 z-40 ${compact ? 'md:w-[26rem]' : 'md:w-80'}`}>
      <div className={`bg-surface-container-lowest rounded-2xl shadow-2xl shadow-on-surface/10 border overflow-hidden transition-colors ${isBreak ? 'border-tertiary/30' : 'border-outline-variant/50'}`}>
        <div className={`h-1 transition-colors ${isBreak ? 'bg-tertiary' : 'signature-gradient'}`} />

        {banner && (
          <div role="status" className={`px-4 py-2 text-xs font-semibold text-center ${isBreak ? 'bg-tertiary/10 text-tertiary' : 'bg-primary/10 text-primary'}`}>
            {banner}
          </div>
        )}

        {compact ? (
          <div className="flex items-center gap-3 px-3 py-2.5">
            <span className={`text-lg font-black font-headline tabular-nums shrink-0 ${isBreak ? 'text-tertiary' : 'text-on-surface'}`}>
              {pomodoro ? formatCountdown(pomodoro.secondsLeft) : formatElapsed(elapsed)}
            </span>
            <div className="flex-1 min-w-0">
              <p className="text-[11px] font-bold text-on-surface-variant truncate">{isBreak ? pomodoro?.phase.label : heading}</p>
              <p className="text-xs font-semibold text-on-surface truncate">{title}</p>
            </div>
            {isBreak
              ? <button type="button" onClick={skipBreak} className="shrink-0 px-3 py-2 rounded-xl border-2 border-tertiary text-tertiary text-xs font-bold hover:bg-tertiary/5 active:scale-95 transition-all">Saltar descanso</button>
              : actionButton}
            <button
              type="button"
              onClick={() => setFolding({ path: pathname, context, compact: false })}
              aria-label="Desplegar el temporizador"
              className="shrink-0 flex text-on-surface-variant hover:text-on-surface"
            >
              <span className="material-symbols-outlined">expand_less</span>
            </button>
          </div>
        ) : (
          <div className="p-4">
            <div className="flex items-start gap-2 mb-4">
              <div className="flex-1 min-w-0">
                <p className="text-xs font-bold text-on-surface-variant mb-0.5">{heading}{headingDetail}</p>
                <p className="text-sm font-semibold text-on-surface line-clamp-2">{title}</p>
              </div>
              <button type="button" onClick={() => setFolding({ path: pathname, context, compact: true })} aria-label="Plegar el temporizador" className="flex text-on-surface-variant hover:text-on-surface">
                <span className="material-symbols-outlined text-xl">expand_more</span>
              </button>
              <button type="button" onClick={onDiscard} aria-label="Descartar la sesión" title="Descartar la sesión" className="flex text-on-surface-variant hover:text-on-surface">
                <span className="material-symbols-outlined text-xl">close</span>
              </button>
            </div>

            <SessionClock clock={clock} />

            <div className="space-y-2">
              {isBreak && (
                <button type="button" onClick={skipBreak} className={`${timerButton} border-tertiary text-tertiary hover:bg-tertiary/5`}>Saltar descanso</button>
              )}
              {actionButton}
              {children}
            </div>
          </div>
        )}

        {error && <p role="alert" className="px-4 pb-3 text-xs text-error">{error.message}</p>}
      </div>
    </div>
  )
}
