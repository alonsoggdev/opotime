import { useMemo, useRef, useState } from 'react'
import type { FreeStudySession } from '../store/appStore'
import { useAppStore } from '../store/appStore'
import { useCreateReview, useEndSession } from '../hooks/useStudySession'
import { useSessionClock } from '../hooks/useSessionClock'
import { useAvailableQuestions } from '../hooks/useTests'
import { useTopics } from '../hooks/useTopics'
import { navigate, usePathname } from '../navigation'
import type { UserTopic } from '../types'
import { PhaseSpotlight } from './PhaseSpotlight'
import { RatingModal } from './RatingModal'
import { ReviewTestModal } from './ReviewTestModal'
import { TimerPanel, timerButton } from './TimerPanel'

// Con menos preguntas, el test no da nota al tema (TestScoringService::MIN_QUESTIONS_PER_TOPIC)
const MIN_QUESTIONS_FOR_TEST = 3

// Sesión libre: un reloj para estudiar lo que se quiera. La nota de cada tema sale de su test, como en la sesión de hoy.
export function FreeTimer({ session, onEnd }: { session: FreeStudySession; onEnd: (savedMinutes: number | null) => void }) {
  const setFreeTopic = useAppStore((s) => s.setFreeTopic)
  const pathname = usePathname()
  const { data: topicsData, error: topicsError } = useTopics()
  const createReview = useCreateReview()
  const endSession = useEndSession()
  const [dialog, setDialog] = useState<'topic' | 'test' | 'rating' | null>(null)
  const clock = useSessionClock(session, dialog === 'rating')
  const panelRef = useRef<HTMLDivElement>(null)

  const { topicId } = session.free
  const topic = topicsData?.topics.find((t) => Number(t.topic_id) === topicId) ?? null
  const { data: questions, error: questionsError } = useAvailableQuestions(
    { mode: 'topics', topic_ids: topicId === null ? [] : [topicId], category_ids: [], include_untagged: false },
    topicId !== null,
  )
  const hasTest = questions !== undefined && questions >= MIN_QUESTIONS_FOR_TEST

  // Leyendo los apuntes de este tema (no los de otro)
  const reading = topic !== null && pathname === '/notes' && new URLSearchParams(window.location.search).get('topic') === String(topicId)

  function finish() {
    endSession.mutate(session.sessionId, {
      onSuccess: ({ session: saved }) => onEnd(Number(saved.duration_minutes ?? 0)),
    })
  }

  function discard() {
    if (window.confirm('¿Descartar la sesión? No se guardará el tiempo. Los tests hechos se mantienen.')) onEnd(null)
  }

  const grade = { label: hasTest ? 'Hacer su test' : 'Ponerme nota', run: () => setDialog(hasTest ? 'test' : 'rating') }
  const action = topic === null ? { label: 'Elegir tema', run: () => setDialog('topic') }
    // Haciendo el test no se ofrece salir a los apuntes
    : pathname === '/tests' ? null
    : !reading ? { label: 'Abrir apuntes', run: () => navigate(`/notes?topic=${topicId}`) }
    : questions === undefined ? null : grade

  return (
    <>
      <TimerPanel
        panelRef={panelRef}
        clock={clock}
        label="Sesión libre"
        heading="Sesión libre"
        title={topic ? `Tema ${topic.topic_number}: ${topic.title}` : 'Estudia lo que quieras'}
        action={action}
        busy={topicsData === undefined || endSession.isPending}
        error={endSession.error ?? createReview.error ?? topicsError ?? questionsError}
        onDiscard={discard}
      >
        {topic && !reading && questions !== undefined && (
          <button type="button" onClick={grade.run} className={`${timerButton} border-primary text-primary hover:bg-primary/5`}>{grade.label}</button>
        )}
        {topic && (
          <button type="button" onClick={() => setDialog('topic')} className={`${timerButton} border-outline-variant text-on-surface hover:bg-surface-container`}>Cambiar de tema</button>
        )}
        <button type="button" onClick={finish} disabled={endSession.isPending} className={`${timerButton} border-outline-variant text-on-surface hover:bg-surface-container`}>
          {endSession.isPending ? 'Guardando…' : 'Terminar y guardar'}
        </button>
      </TimerPanel>

      {clock.spotlight !== null && <PhaseSpotlight key={clock.spotlight} clock={clock} panelRef={panelRef} />}
      {dialog === 'topic' && topicsData && (
        <TopicDialog
          topics={topicsData.topics}
          currentId={topicId}
          onChoose={(id) => { setFreeTopic(id); setDialog(null) }}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'test' && topic && <ReviewTestModal topic={topic} onClose={() => setDialog(null)} />}
      {dialog === 'rating' && topic && (
        <RatingModal
          topicTitle={topic.title}
          topicNumber={topic.topic_number}
          sessionId={session.sessionId}
          // Sin session_id: la nota no cierra la sesión. Al guardarla se puede elegir otro tema.
          onSubmit={(score) => createReview.mutate(
            { topic_id: Number(topic.topic_id), performance_score: score },
            { onSuccess: () => { setFreeTopic(null); setDialog(null) }, onError: () => setDialog(null) },
          )}
          isSubmitting={createReview.isPending}
        />
      )}
    </>
  )
}

function TopicDialog({ topics, currentId, onChoose, onClose }: {
  topics: UserTopic[]
  currentId: number | null
  onChoose: (topicId: number) => void
  onClose: () => void
}) {
  const [search, setSearch] = useState('')
  const found = useMemo(() => {
    const q = search.trim().toLowerCase()
    return topics
      .filter((t) => !q || t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q))
      .sort((a, b) => a.topic_number - b.topic_number)
  }, [topics, search])

  return (
    <div role="dialog" aria-modal="true" aria-label="Elegir tema" className="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-black/50 backdrop-blur-sm" onClick={onClose} onKeyDown={(e) => { if (e.key === 'Escape') onClose() }}>
      <div className="bg-surface w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl flex flex-col max-h-[90vh] overflow-hidden" onClick={(e) => e.stopPropagation()}>
        <div className="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
          <h3 className="text-lg font-headline font-bold text-on-surface">¿Qué tema quieres estudiar?</h3>
          <button type="button" onClick={onClose} aria-label="Cerrar" className="flex p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container-high transition-colors">
            <span className="material-symbols-outlined text-xl">close</span>
          </button>
        </div>
        <div className="px-4 pb-3 border-b border-outline-variant/20">
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Buscar temas..."
            aria-label="Buscar temas"
            autoFocus
            className="w-full px-4 py-2 bg-surface-container-low text-on-surface rounded-full text-sm outline-none focus:ring-2 focus:ring-primary/40"
          />
        </div>
        <ul className="flex-1 overflow-y-auto divide-y divide-outline-variant/10">
          {found.map((t) => (
            <li key={t.topic_id}>
              <button
                type="button"
                onClick={() => onChoose(Number(t.topic_id))}
                aria-current={Number(t.topic_id) === currentId || undefined}
                className={`w-full px-5 py-3 text-left hover:bg-surface-container-low transition-colors ${Number(t.topic_id) === currentId ? 'bg-primary/5' : ''}`}
              >
                <span className="block text-sm text-on-surface"><span className="font-bold text-primary">{t.topic_number}.</span> {t.title}</span>
                {t.category && <span className="text-[11px] text-on-surface-variant">{t.category}</span>}
              </button>
            </li>
          ))}
          {found.length === 0 && <li className="py-12 text-center text-sm text-on-surface-variant">Sin resultados</li>}
        </ul>
      </div>
    </div>
  )
}
