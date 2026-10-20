import { FORMAT_OPTIONS, PENALTY_OPTIONS, hasTest } from '../utils/examFormat'
import type { ExamFormatValue } from '../utils/examFormat'

// Formato del examen + configuración del ejercicio tipo test.
// Se usa en el onboarding (Dashboard → ExamInfoForm) y en la página de Oposición.

const OPTIONS_COUNT = ['2', '3', '4', '5']

export function ExamFormatFields({
  value,
  onChange,
  variant = 'boxed',
}: {
  value: ExamFormatValue
  onChange: (value: ExamFormatValue) => void
  variant?: 'boxed' | 'underline'
}) {
  const set = <K extends keyof ExamFormatValue>(key: K, v: ExamFormatValue[K]) => onChange({ ...value, [key]: v })

  const inputClass = variant === 'underline'
    ? 'w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0'
    : 'w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors'
  const labelClass = variant === 'underline'
    ? 'block text-sm font-semibold text-on-surface'
    : 'block text-xs font-semibold text-on-surface-variant mb-1.5'

  function chip(active: boolean) {
    return `px-3 py-1.5 rounded-lg text-sm font-semibold transition-all active:scale-[0.97] ${
      active
        ? 'bg-primary text-on-primary'
        : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
    }`
  }

  return (
    <div className="space-y-5">
      <div className="space-y-2">
        <p className={labelClass}>¿Cómo es el examen teórico?</p>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
          {FORMAT_OPTIONS.map((opt) => {
            const active = value.exam_format === opt.value
            return (
              <button
                key={opt.value}
                type="button"
                onClick={() => set('exam_format', opt.value)}
                className={`flex sm:flex-col items-center sm:items-start gap-3 sm:gap-1 text-left rounded-xl border px-3 py-3 transition-all active:scale-[0.98] ${
                  active
                    ? 'border-primary bg-primary/5'
                    : 'border-outline-variant/60 hover:bg-surface-container-low'
                }`}
              >
                <span
                  className={`material-symbols-outlined text-xl ${active ? 'text-primary' : 'text-on-surface-variant'}`}
                  style={active ? { fontVariationSettings: "'FILL' 1" } : {}}
                >
                  {opt.icon}
                </span>
                <span>
                  <span className={`block text-sm font-semibold ${active ? 'text-primary' : 'text-on-surface'}`}>{opt.label}</span>
                  <span className="block text-xs text-on-surface-variant leading-snug">{opt.description}</span>
                </span>
              </button>
            )
          })}
        </div>
      </div>

      {hasTest(value.exam_format) && (
        <div className="space-y-5 rounded-xl bg-surface-container-low/60 p-4">
          <div className="grid grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <label className={labelClass}>Nº de preguntas</label>
              <input
                type="number"
                min="1"
                value={value.test_question_count}
                onChange={(e) => set('test_question_count', e.target.value)}
                placeholder="Ej. 100"
                className={inputClass}
              />
            </div>
            <div className="space-y-1.5">
              <label className={labelClass}>Duración (min)</label>
              <input
                type="number"
                min="1"
                value={value.test_duration_minutes}
                onChange={(e) => set('test_duration_minutes', e.target.value)}
                placeholder="Ej. 90"
                className={inputClass}
              />
            </div>
          </div>

          <div className="space-y-2">
            <p className={labelClass}>Respuestas por pregunta</p>
            <div className="flex flex-wrap gap-2">
              {OPTIONS_COUNT.map((n) => (
                <button key={n} type="button" onClick={() => set('test_options_count', n)} className={chip(value.test_options_count === n)}>
                  {n}
                </button>
              ))}
            </div>
          </div>

          <div className="space-y-2">
            <p className={labelClass}>¿Cuánto resta cada fallo?</p>
            <div className="flex flex-wrap gap-2">
              {PENALTY_OPTIONS.map((opt) => (
                <button key={opt.value} type="button" onClick={() => set('test_penalty', opt.value)} className={chip(value.test_penalty === opt.value)}>
                  {opt.label}
                </button>
              ))}
            </div>
            <p className="text-xs text-on-surface-variant">
              Lo habitual es que cada fallo reste una fracción de acierto (por ejemplo, 3 fallos anulan 1 acierto con 1/3).
            </p>
          </div>
        </div>
      )}
    </div>
  )
}
