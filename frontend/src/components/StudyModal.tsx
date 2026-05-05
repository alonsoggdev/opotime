import { useEffect, useState } from 'react'
import { usePreferences, useUpdatePreference } from '../hooks/usePreferences'
import type { UserTopic } from '../types'

interface Props {
  topic: UserTopic
  onStart: (pomodoroEnabled: boolean) => void
  onClose: () => void
  isStarting: boolean
}

export function StudyModal({ topic, onStart, onClose, isStarting }: Props) {
  const { data: prefs } = usePreferences()
  const { mutate: updatePref } = useUpdatePreference()
  const [pomodoro, setPomodoro] = useState(false)

  useEffect(() => {
    if (prefs !== undefined) {
      setPomodoro(prefs.pomodoro_enabled === '1')
    }
  }, [prefs])

  function handleTogglePomodoro(value: boolean) {
    setPomodoro(value)
    updatePref({ key: 'pomodoro_enabled', value: value ? '1' : '0' })
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
      {/* Backdrop */}
      <div
        className="absolute inset-0 bg-on-surface/30 backdrop-blur-sm"
        onClick={onClose}
      />

      {/* Modal */}
      <div className="relative bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        {/* Colored top accent */}
        <div className="h-1 signature-gradient" />

        <div className="p-8">
          {/* Icon + header */}
          <div className="flex items-start gap-4 mb-6">
            <div className="w-12 h-12 rounded-xl signature-gradient flex items-center justify-center shrink-0">
              <span
                className="material-symbols-outlined text-on-primary text-2xl"
                style={{ fontVariationSettings: "'FILL' 1" }}
              >
                menu_book
              </span>
            </div>
            <div>
              <p className="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-1">
                Tema {topic.topic_number}
              </p>
              <h3 className="font-headline text-xl font-extrabold text-on-surface leading-snug">
                {topic.title}
              </h3>
            </div>
          </div>

          <p className="text-sm text-on-surface-variant leading-relaxed mb-8">
            Cuando termines de estudiar este tema, vuelve aquí para puntuar tu nivel de memorización.
            Eso nos permitirá calcular cuándo necesitas repasarlo.
          </p>

          {/* Pomodoro switch */}
          <div className="flex items-center justify-between bg-surface-container-low rounded-xl px-4 py-3.5 mb-8 hover:bg-surface-container transition-colors cursor-default">
            <div className="flex items-center gap-3">
              <span className="text-xl">⏱️</span>
              <div>
                <p className="text-sm font-semibold text-on-surface">Modo concentración</p>
                <p className="text-xs text-on-surface-variant">
                  {pomodoro ? 'Método pomodoro · 25 min trabajo · 5 min descanso' : 'Cronómetro libre'}
                </p>
              </div>
            </div>
            <button
              type="button"
              role="switch"
              aria-checked={pomodoro}
              onClick={() => handleTogglePomodoro(!pomodoro)}
              className={`relative w-11 h-6 rounded-full transition-colors focus:outline-none ${
                pomodoro ? 'bg-primary' : 'bg-surface-container-highest'
              }`}
            >
              <span
                className={`absolute top-0.5 left-0.5 w-5 h-5 bg-white rounded-full shadow transition-transform ${
                  pomodoro ? 'translate-x-5' : 'translate-x-0'
                }`}
              />
            </button>
          </div>

          {/* Actions */}
          <div className="flex gap-3">
            <button
              type="button"
              onClick={onClose}
              className="flex-1 py-3 rounded-xl font-bold text-on-surface-variant border border-outline-variant hover:bg-surface-container active:scale-[0.97] transition-all"
            >
              Cancelar
            </button>
            <button
              type="button"
              onClick={() => onStart(pomodoro)}
              disabled={isStarting}
              className="flex-[2] py-3 rounded-xl font-bold signature-gradient text-on-primary transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
            >
              {isStarting ? (
                'Iniciando...'
              ) : (
                <>
                  <span
                    className="material-symbols-outlined text-base"
                    style={{ fontVariationSettings: "'FILL' 1" }}
                  >
                    play_arrow
                  </span>
                  Empezar
                </>
              )}
            </button>
          </div>
        </div>
      </div>
    </div>
  )
}
