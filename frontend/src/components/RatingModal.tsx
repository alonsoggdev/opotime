import { useState } from 'react'
import { ScoreSlider } from './ScoreSlider'
import { PASS_SCORE } from '../utils/scoreScale'

interface Props {
  topicTitle: string
  topicNumber: number
  sessionId: number
  onSubmit: (score: number, sessionId: number) => void
  isSubmitting: boolean
}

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

          {/* Nota 0–10 con medios puntos */}
          <div className="mb-8">
            <ScoreSlider value={selected} onChange={setSelected} context="review" />
          </div>

          <p className="text-xs text-on-surface-variant mb-6">Con 3 o más preguntas de este tema en tu banco, la nota saldrá de su test.</p>

          {/* SM-2 hint */}
          {selected !== null && (
            <div className="flex items-center gap-2 bg-surface-container-low rounded-lg px-3 py-2 mb-6">
              <span className="material-symbols-outlined text-on-surface-variant text-base">
                schedule
              </span>
              <p className="text-xs text-on-surface-variant">
                {selected >= PASS_SCORE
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
