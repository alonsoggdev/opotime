import { useState } from 'react'
import { useAppStore } from '../store/appStore'
import { useCreateReview } from '../hooks/useStudySession'
import { StudyTimer } from './StudyTimer'
import { RatingModal } from './RatingModal'
import { FocusTimer } from './FocusTimer'
import { formatMinutes } from '../utils/examFormat'

// Temporizador de estudio y valoración final. Vive en el layout, así sigue visible
// y controlable desde cualquier pantalla mientras hay una sesión en curso.
export function StudySessionHost() {
  const { activeSession, clearActiveSession } = useAppStore()
  const [rating, setRating] = useState(false)
  const { mutate: createReview, isPending } = useCreateReview()
  // Minutos de la última sesión de hoy guardada, para confirmarlo
  const [savedMinutes, setSavedMinutes] = useState<number | null>(null)

  if (!activeSession) {
    return savedMinutes === null ? null : (
      <div id="study-timer" role="status" className="fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:bottom-6 md:w-80 z-40 flex items-center gap-3 rounded-2xl bg-surface-container-lowest border border-outline-variant/50 shadow-2xl shadow-on-surface/10 px-4 py-3">
        <span className="material-symbols-outlined text-primary">task_alt</span>
        <p className="flex-1 text-sm font-semibold text-on-surface">
          {savedMinutes > 0 ? `Sesión guardada: ${formatMinutes(savedMinutes)} de estudio.` : 'Sesión guardada.'}
        </p>
        <button type="button" onClick={() => setSavedMinutes(null)} aria-label="Cerrar" className="flex text-on-surface-variant hover:text-on-surface">
          <span className="material-symbols-outlined text-xl">close</span>
        </button>
      </div>
    )
  }

  if (activeSession.daily) {
    return <FocusTimer key={activeSession.sessionId} session={activeSession} onEnd={(minutes) => { clearActiveSession(); setSavedMinutes(minutes) }} />
  }
  const topicId = activeSession.topicId

  function handleSubmit(score: number, sessionId: number) {
    createReview(
      { topic_id: topicId, session_id: sessionId, performance_score: score },
      {
        onSuccess: () => {
          clearActiveSession()
          setSavedMinutes(null)
          setRating(false)
        },
      },
    )
  }

  return (
    <>
      <StudyTimer
        session={activeSession}
        isPaused={rating}
        onFinish={() => setRating(true)}
        onDiscard={() => { clearActiveSession(); setSavedMinutes(null); setRating(false) }}
      />
      {rating && (
        <RatingModal
          topicTitle={activeSession.topicTitle}
          topicNumber={activeSession.topicNumber}
          sessionId={activeSession.sessionId}
          onSubmit={handleSubmit}
          isSubmitting={isPending}
        />
      )}
    </>
  )
}
