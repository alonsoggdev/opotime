import { useState } from 'react'
import { formatCountdown, formatElapsed } from '../hooks/useSessionClock'
import type { SessionClock as Clock } from '../hooks/useSessionClock'
import { notificationPermission, requestNotificationPermission } from '../utils/notifications'
import type { NotifyPermission } from '../utils/notifications'

// Tiempo de la sesión en grande: cronómetro libre o fase del pomodoro, con el permiso para sus avisos
export function SessionClock({ clock }: { clock: Clock }) {
  const { elapsed, pomodoro, isBreak, workCount } = clock
  const [permission, setPermission] = useState<NotifyPermission>(notificationPermission)

  return (
    <>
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
    </>
  )
}
