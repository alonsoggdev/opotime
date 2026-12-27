import { useState } from 'react'
import { useAppStore } from '../store/appStore'
import { useCreateReview, useEndSession } from '../hooks/useStudySession'
import { useCreateSessionTest, useDailySession } from '../hooks/useDailySession'
import { openTestInApp } from '../utils/practice'
import { StudyTimer } from './StudyTimer'
import { RatingModal } from './RatingModal'
import { FocusTimer } from './FocusTimer'
import { FreeTimer } from './FreeTimer'
import { formatMinutes } from '../utils/examFormat'

// Temporizador de estudio y valoración final. Vive en el layout, así sigue visible
// y controlable desde cualquier pantalla mientras hay una sesión en curso.
export function StudySessionHost() {
  const { activeSession, clearActiveSession } = useAppStore()
  const [rating, setRating] = useState(false)
  const { mutate: createReview, isPending } = useCreateReview()
  const { data: today } = useDailySession(activeSession !== null)
  const createTest = useCreateSessionTest()
  const endSession = useEndSession()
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
  if (activeSession.free) {
    return <FreeTimer key={activeSession.sessionId} session={activeSession} onEnd={(minutes) => { clearActiveSession(); setSavedMinutes(minutes) }} />
  }
  const { topicId, sessionId: currentId } = activeSession
  // Con preguntas, la nota sale de su test; solo se pone a mano si no las tiene
  const hasTest = today !== undefined
    && [...today.new_topics, ...today.review_topics, ...today.extra_topics].some((t) => t.topic_id === Number(topicId) && !t.self_rated)

  function handleFinish() {
    if (!hasTest) {
      setRating(true)
      return
    }
    createTest.mutate({ topicId: Number(topicId) }, {
      onSuccess: (test) => endSession.mutate(currentId, {
        onSuccess: ({ session: saved }) => {
          clearActiveSession()
          setSavedMinutes(Number(saved.duration_minutes ?? 0))
          openTestInApp(test.test_id)
        },
      }),
    })
  }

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
        hasTest={hasTest}
        isFinishing={createTest.isPending || endSession.isPending}
        error={createTest.error ?? endSession.error}
        onFinish={handleFinish}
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
