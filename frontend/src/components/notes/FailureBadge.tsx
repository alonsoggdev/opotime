import { useContext } from 'react'
import { FailureProgressContext, summarize } from './failureProgress'

// "2 de 4 aciertos" o "Superado" en las tarjetas y recuadros que vienen de una pregunta fallada
export function FailureBadge({ questionIds }: { questionIds: number[] }) {
  const progress = summarize(questionIds, useContext(FailureProgressContext))
  if (!progress) return null

  const next = progress.due_date
    ? new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' }).format(new Date(`${progress.due_date}T12:00:00`))
    : ''

  return (
    <span
      className="note-failure-badge"
      data-learned={progress.learned}
      title={progress.learned
        ? 'Has acertado en todos los repasos: ya puedes quitarlo de los apuntes'
        : `Aciertos en los repasos espaciados desde el último fallo. Vuelve a tocar el ${next}`}
    >
      <span className="material-symbols-outlined" style={{ fontSize: 14 }}>{progress.learned ? 'check_circle' : 'trending_up'}</span>
      {progress.learned ? 'Superado' : `${progress.step} de ${progress.steps_total} aciertos`}
    </span>
  )
}
