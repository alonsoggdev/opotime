import { useState } from 'react'

interface Props {
  topicTitle: string
  topicNumber: number
  sessionId: number
  onSubmit: (score: number, sessionId: number) => void
  isSubmitting: boolean
}

interface Rating {
  score: number
  emoji: string
  label: string
  description: string
  colorClass: string
  selectedClass: string
}

const RATINGS: Rating[] = [
  {
    score: 0,
    emoji: '😶',
    label: 'Nada',
    description: 'No lo recordé en absoluto',
    colorClass: 'text-error border-error/20',
    selectedClass: 'bg-error text-on-error border-error',
  },
  {
    score: 1,
    emoji: '😕',
    label: 'Muy poco',
    description: 'Recordé apenas fragmentos',
    colorClass: 'text-error border-error/20',
    selectedClass: 'bg-error text-on-error border-error',
  },
  {
    score: 2,
    emoji: '😐',
    label: 'Regular',
    description: 'Con mucha dificultad',
    colorClass: 'text-tertiary border-tertiary/20',
    selectedClass: 'bg-tertiary text-on-tertiary border-tertiary',
  },
  {
    score: 3,
    emoji: '🙂',
    label: 'Bien',
    description: 'Con algo de esfuerzo',
    colorClass: 'text-secondary border-secondary/20',
    selectedClass: 'bg-secondary text-on-secondary border-secondary',
  },
  {
    score: 4,
    emoji: '😊',
    label: 'Muy bien',
    description: 'Con pequeño esfuerzo',
    colorClass: 'text-primary border-primary/20',
    selectedClass: 'bg-primary text-on-primary border-primary',
  },
  {
    score: 5,
    emoji: '🤩',
    label: 'Perfecto',
    description: 'Sin ningún esfuerzo',
    colorClass: 'text-primary border-primary/20',
    selectedClass: 'bg-primary text-on-primary border-primary',
  },
]

export function RatingModal({ topicTitle, topicNumber, sessionId, onSubmit, isSubmitting }: Props) {
  const [selected, setSelected] = useState<number | null>(null)

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
      {/* Backdrop */}
      <div className="absolute inset-0 bg-on-surface/30 backdrop-blur-sm" />

      {/* Modal */}
      <div className="relative bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
        <div className="h-1 signature-gradient" />

        <div className="p-8">
          {/* Header */}
          <div className="mb-6">
            <p className="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-1">
              Tema {topicNumber} · Autoevaluación
            </p>
            <h3 className="font-headline text-2xl font-extrabold text-on-surface mb-1">
              ¿Cómo fue el repaso?
            </h3>
            <p className="text-sm text-on-surface-variant truncate">{topicTitle}</p>
          </div>

          {/* Rating grid */}
          <div className="grid grid-cols-3 gap-3 mb-8">
            {RATINGS.map((r) => {
              const isSelected = selected === r.score
              return (
                <button
                  key={r.score}
                  type="button"
                  onClick={() => setSelected(r.score)}
                  className={`flex flex-col items-center gap-1.5 p-4 rounded-xl border-2 transition-all active:scale-95 ${
                    isSelected
                      ? r.selectedClass
                      : `bg-surface-container border-outline-variant/40 hover:border-outline hover:bg-surface-container-high hover:scale-105 ${r.colorClass}`
                  }`}
                >
                  <span className="text-2xl leading-none">{r.emoji}</span>
                  <span className="text-xs font-black uppercase tracking-wider leading-none">
                    {r.label}
                  </span>
                  <span
                    className={`text-[10px] leading-tight text-center ${
                      isSelected ? 'opacity-80' : 'opacity-60'
                    }`}
                  >
                    {r.description}
                  </span>
                </button>
              )
            })}
          </div>

          {/* SM-2 hint */}
          {selected !== null && (
            <div className="flex items-center gap-2 bg-surface-container-low rounded-lg px-3 py-2 mb-6">
              <span className="material-symbols-outlined text-on-surface-variant text-base">
                schedule
              </span>
              <p className="text-xs text-on-surface-variant">
                {selected >= 3
                  ? 'El sistema programará el próximo repaso según el algoritmo de repetición espaciada.'
                  : 'El tema se reprogramará para mañana para reforzar la memorización.'}
              </p>
            </div>
          )}

          {/* Submit */}
          <button
            type="button"
            onClick={() => selected !== null && onSubmit(selected, sessionId)}
            disabled={selected === null || isSubmitting}
            className="w-full py-3.5 rounded-xl font-bold signature-gradient text-on-primary transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none"
          >
            {isSubmitting ? 'Guardando...' : 'Confirmar y continuar'}
          </button>
        </div>
      </div>
    </div>
  )
}
