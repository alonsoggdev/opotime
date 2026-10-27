import type { Exam } from '../types'
import { typeIcon } from '../utils/examFormat'

// Selector de prueba para páginas que trabajan con una prueba concreta (simulacros, tests...).
// Con una sola prueba no se muestra nada. Con allLabel añade una opción "todas" (valor null).
export function ExamSelector({
  exams,
  value,
  onChange,
  allLabel,
  className = '',
}: {
  exams: Exam[]
  value: number | null
  onChange: (id: number | null) => void
  allLabel?: string
  className?: string
}) {
  if (exams.length < 2) return null

  return (
    <div className={`flex items-center gap-2 flex-wrap ${className}`}>
      <span className="text-xs font-semibold text-on-surface-variant">Prueba:</span>
      {allLabel && (
        <button
          type="button"
          onClick={() => onChange(null)}
          className={`px-3 py-1.5 rounded-full text-xs font-semibold transition-all active:scale-[0.97] ${
            value === null
              ? 'bg-primary text-on-primary'
              : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
          }`}
        >
          {allLabel}
        </button>
      )}
      {exams.map((exam) => {
        const active = exam.id === value
        return (
          <button
            key={exam.id}
            type="button"
            onClick={() => onChange(exam.id)}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold transition-all active:scale-[0.97] ${
              active
                ? 'bg-primary text-on-primary'
                : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
            }`}
          >
            <span className="material-symbols-outlined text-[14px]">{typeIcon(exam.type)}</span>
            {exam.position}. {exam.name}
          </button>
        )
      })}
    </div>
  )
}
