import { useState } from 'react'
import { useAppStore } from '../store/appStore'
import { useCreateReview } from '../hooks/useStudySession'
import { StudyTimer } from './StudyTimer'
import { RatingModal } from './RatingModal'

// Temporizador de estudio y valoración final. Vive en el layout, así sigue visible
// y controlable desde cualquier pantalla mientras hay una sesión en curso.
export function StudySessionHost() {
  const { activeSession, clearActiveSession } = useAppStore()
  const [rating, setRating] = useState(false)
  const { mutate: createReview, isPending } = useCreateReview()

  if (!activeSession) return null

  function handleSubmit(score: number, sessionId: number) {
    if (!activeSession) return
    createReview(
      { topic_id: activeSession.topicId, session_id: sessionId, performance_score: score },
      {
        onSuccess: () => {
          clearActiveSession()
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
        onDiscard={() => { clearActiveSession(); setRating(false) }}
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
