import { useState } from 'react'
import { useUpdateSessionPreference } from '../hooks/useDailySession'

const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom']

function parse(value: string | undefined): Record<string, number> {
  try {
    return (JSON.parse(value ?? '{}') as Record<string, number> | null) ?? {}
  } catch {
    return {}
  }
}

// Minutos de estudio de cada día de la semana: ajustan el tamaño de la sesión de Hoy
export function StudyMinutesSettings({ value }: { value: string | undefined }) {
  const { mutate, isPending, error } = useUpdateSessionPreference()
  // Lo que se está escribiendo, hasta salir de la casilla
  const [draft, setDraft] = useState<Record<string, string>>({})
  const saved = parse(value)

  function commit(key: string) {
    const text = draft[key]
    if (text === undefined) return
    const minutes = Math.min(960, Math.max(0, Math.round(Number(text) || 0)))
    if (minutes === (saved[key] ?? 0)) {
      setDraft({})
      return
    }
    mutate({ key: 'study_minutes', value: JSON.stringify({ ...saved, [key]: minutes }) }, { onSettled: () => setDraft({}) })
  }

  return (
    <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mt-6">
      <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-1">Tiempo de estudio</h2>
      <p className="text-xs text-on-surface-variant mb-4">
        Minutos que sueles tener cada día. La sesión de Hoy ajusta el repaso a ese tiempo; si un día cambia, indícalo allí.
        Vacío: repaso de 25 preguntas, o de 40 si se te acumulan muchos temas.
      </p>
      <div className="grid grid-cols-4 sm:grid-cols-7 gap-2">
        {WEEKDAYS.map((label, i) => {
          const key = String(i + 1)
          return (
            <label key={key} className="text-[11px] font-semibold text-on-surface-variant text-center">
              {label}
              <input
                type="number"
                inputMode="numeric"
                min={0}
                max={960}
                step={15}
                disabled={isPending}
                placeholder="–"
                value={draft[key] ?? (saved[key] ? String(saved[key]) : '')}
                onChange={(e) => setDraft({ ...draft, [key]: e.target.value })}
                onBlur={() => commit(key)}
                onKeyDown={(e) => { if (e.key === 'Enter') e.currentTarget.blur() }}
                className="mt-1 w-full bg-surface border border-outline-variant rounded-xl px-1 py-2 text-sm text-center text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
              />
            </label>
          )
        })}
      </div>
      {error && <p className="text-xs text-error mt-3">{error.message}</p>}
    </div>
  )
}
