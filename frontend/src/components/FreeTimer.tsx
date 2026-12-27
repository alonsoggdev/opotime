import { useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import type { FreeStudySession } from '../store/appStore'
import { useAppStore } from '../store/appStore'
import { useTestResultStore } from '../store/testResultStore'
import { useCreateFreeTest } from '../hooks/useDailySession'
import { useCreateReview, useEndSession } from '../hooks/useStudySession'
import { useSessionClock } from '../hooks/useSessionClock'
import { useAvailableQuestions, useTest } from '../hooks/useTests'
import { useTopics } from '../hooks/useTopics'
import { navigate, usePathname } from '../navigation'
import type { UserTopic } from '../types'
import { openTestInApp } from '../utils/practice'
import { PhaseSpotlight } from './PhaseSpotlight'
import { RatingModal } from './RatingModal'
import { TimerPanel, timerButton } from './TimerPanel'

// Con menos preguntas, el test no da nota al tema (TestScoringService::MIN_QUESTIONS_PER_TOPIC)
const MIN_QUESTIONS_FOR_TEST = 3

const mainOutline = `${timerButton} border-primary text-primary hover:bg-primary/5`
const softOutline = `${timerButton} border-outline-variant text-on-surface hover:bg-surface-container`

// Sesión libre: elegir tema → apuntes → su test → otro tema o terminar. Con varios temas, acaba con un test que los mezcla.
export function FreeTimer({ session, onEnd }: { session: FreeStudySession; onEnd: (savedMinutes: number | null) => void }) {
  const updateFree = useAppStore((s) => s.updateFree)
  const resultSlot = useTestResultStore((s) => s.slot)
  const pathname = usePathname()
  const { data: topicsData, error: topicsError } = useTopics()
  const createTest = useCreateFreeTest()
  const createReview = useCreateReview()
  const endSession = useEndSession()
  const { topicId, testId = null, final = false, studied: before = [] } = session.free
  // Al empezar pregunta directamente qué tema
  const [dialog, setDialog] = useState<'topic' | 'rating' | null>(topicId === null && testId === null ? 'topic' : null)
  const clock = useSessionClock(session, dialog === 'rating')
  const panelRef = useRef<HTMLDivElement>(null)

  const topic = topicsData?.topics.find((t) => Number(t.topic_id) === topicId) ?? null
  const { data: questions, error: questionsError } = useAvailableQuestions(
    { mode: 'topics', topic_ids: topicId === null ? [] : [topicId], category_ids: [], include_untagged: false },
    topicId !== null,
  )
  // Sin poder contarlas se intenta el test: el servidor avisa si no hay
  const hasTest = questionsError !== null || (questions !== undefined && questions >= MIN_QUESTIONS_FOR_TEST)
  const { data: detail, error: testError } = useTest(testId)
  const test = testId !== null ? detail?.test : undefined
  const testDone = test?.status === 'completed'
  const studied = testDone && !final && topicId !== null && !before.includes(topicId) ? [...before, topicId] : before
  const stage = testId !== null && !testError ? (testDone ? 'tested' : 'testing') : topicId !== null ? 'studying' : 'choosing'
  const finished = final && stage === 'tested'

  // Leyendo los apuntes de este tema (no los de otro)
  const reading = topicId !== null && pathname === '/notes' && new URLSearchParams(window.location.search).get('topic') === String(topicId)

  function save() {
    endSession.mutate(session.sessionId, {
      onSuccess: ({ session: saved }) => onEnd(Number(saved.duration_minutes ?? 0)),
    })
  }

  function startTest(topicIds: number[], isFinal: boolean) {
    createTest.mutate(topicIds, {
      onSuccess: ({ test_id }) => {
        updateFree(isFinal ? { topicId: null, testId: test_id, final: true, studied: topicIds } : { testId: test_id, final: false })
        openTestInApp(test_id)
      },
    })
  }

  const withFinal = studied.length > 1 && !final
  function finish() {
    setDialog(null)
    if (withFinal) startTest(studied, true)
    else save()
  }

  function choose(id: number) {
    updateFree({ topicId: id, testId: null, final: false, studied })
    setDialog(null)
    navigate(`/notes?topic=${id}`)
  }

  function discard() {
    if (window.confirm('¿Descartar la sesión? No se guardará el tiempo. Los tests hechos se mantienen.')) onEnd(null)
  }

  const busy = topicsData === undefined || createTest.isPending || endSession.isPending
  const grade = {
    label: hasTest ? 'He terminado: hacer el test' : 'He terminado: ponerme nota',
    run: () => { if (hasTest && topicId !== null) startTest([topicId], false); else setDialog('rating') },
  }
  const chooseNext = { label: studied.length > 0 ? 'Elegir el siguiente tema' : 'Elegir tema', run: () => setDialog('topic') }

  function mainAction(): { label: string; run: () => void } | null {
    if (finished) return { label: 'Terminar y guardar', run: save }
    switch (stage) {
      case 'testing':
        return pathname === '/tests' || testId === null ? null : { label: 'Continuar test', run: () => openTestInApp(testId) }
      case 'studying':
        if (!reading) return { label: 'Abrir apuntes', run: () => navigate(`/notes?topic=${topicId}`) }
        return questions === undefined && !questionsError ? null : grade
      default:
        return chooseNext
    }
  }

  const action = mainAction()
  const result = test && testDone ? `${test.correct_count} de ${test.question_count} bien` : ''
  const topicTitle = topic ? `Tema ${topic.topic_number}: ${topic.title}` : 'Cargando…'
  const title = finished ? `Test final hecho: ${result}`
    : stage === 'tested' ? `Test hecho: ${result}. ¿Estudias otro tema o terminas?`
      : stage === 'testing' ? (final ? 'Test final de los temas estudiados' : `Test del ${topicTitle.replace('Tema', 'tema')}`)
        : stage === 'studying' ? topicTitle
          : studied.length > 0 ? '¿Estudias otro tema o terminas?' : '¿Qué tema vas a estudiar?'

  return (
    <>
      <TimerPanel
        panelRef={panelRef}
        clock={clock}
        label="Sesión libre"
        heading="Sesión libre"
        headingDetail={studied.length > 0 ? ` · ${studied.length} ${studied.length === 1 ? 'tema hecho' : 'temas hechos'}` : ''}
        title={title}
        action={action && { ...action, label: createTest.isPending ? 'Preparando…' : endSession.isPending ? 'Guardando…' : action.label }}
        busy={busy}
        error={createTest.error ?? endSession.error ?? createReview.error ?? topicsError}
        onDiscard={discard}
        // En la pantalla de resultado ya se pregunta en la propia página
        asking={stage === 'tested' && resultSlot === null}
        context={`${stage}-${testId}`}
      >
        {stage === 'studying' && !reading && (questions !== undefined || questionsError) && (
          <button type="button" onClick={grade.run} disabled={busy} className={mainOutline}>{grade.label}</button>
        )}
        {stage === 'studying' && (
          <button type="button" onClick={() => setDialog('topic')} disabled={busy} className={softOutline}>Cambiar de tema</button>
        )}
        {!finished && (
          <button type="button" onClick={finish} disabled={busy} className={softOutline}>
            {withFinal ? 'Terminar con el test final' : final ? 'Terminar sin acabar el test' : 'Terminar sesión'}
          </button>
        )}
        {withFinal && (
          <button type="button" onClick={save} disabled={busy} className="block mx-auto pt-1 text-xs font-semibold text-on-surface-variant hover:text-on-surface hover:underline disabled:opacity-60">
            Terminar sin test final
          </button>
        )}
      </TimerPanel>

      {stage === 'tested' && resultSlot !== null && createPortal(
        <section aria-label="Sesión libre" className="rounded-2xl border-2 border-primary bg-surface-container-lowest p-5 space-y-4">
          <div>
            <h3 className="text-lg font-bold font-headline text-on-surface">{finished ? 'Has acabado la sesión libre' : '¿Estudias otro tema o terminas?'}</h3>
            {withFinal && (
              <p className="mt-1 text-sm text-on-surface-variant">Llevas {studied.length} temas. Si terminas, haces antes un test final que los mezcla.</p>
            )}
          </div>
          <div className="flex flex-col sm:flex-row gap-2">
            {!finished && (
              <button type="button" onClick={chooseNext.run} disabled={busy} className="flex-1 py-2.5 rounded-xl font-bold text-sm signature-gradient text-on-primary transition-all active:scale-95 disabled:opacity-60">
                Pasar a otro tema
              </button>
            )}
            <button type="button" onClick={finished ? save : finish} disabled={busy} className={`flex-1 ${finished ? mainOutline : softOutline}`}>
              {createTest.isPending ? 'Preparando…' : endSession.isPending ? 'Guardando…' : finished ? 'Terminar y guardar' : withFinal ? 'Terminar con el test final' : 'Terminar sesión'}
            </button>
          </div>
          {withFinal && (
            <button type="button" onClick={save} disabled={busy} className="text-xs font-semibold text-on-surface-variant hover:text-on-surface hover:underline disabled:opacity-60">
              Terminar sin test final
            </button>
          )}
          {(createTest.error ?? endSession.error) && <p role="alert" className="text-sm text-error">{(createTest.error ?? endSession.error)?.message}</p>}
        </section>,
        resultSlot,
      )}

      {clock.spotlight !== null && <PhaseSpotlight key={clock.spotlight} clock={clock} panelRef={panelRef} />}
      {dialog === 'topic' && topicsData && (
        <TopicDialog
          topics={topicsData.topics}
          currentId={topicId}
          studied={studied}
          onChoose={choose}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'rating' && topic && (
        <RatingModal
          topicTitle={topic.title}
          topicNumber={topic.topic_number}
          sessionId={session.sessionId}
          // Sin session_id: la nota no cierra la sesión, que pregunta por el siguiente tema
          onSubmit={(score) => createReview.mutate(
            { topic_id: Number(topic.topic_id), performance_score: score },
            { onSuccess: () => { updateFree({ topicId: null, testId: null }); setDialog('topic') }, onError: () => setDialog(null) },
          )}
          isSubmitting={createReview.isPending}
        />
      )}
    </>
  )
}

function TopicDialog({ topics, currentId, studied, onChoose, onClose }: {
  topics: UserTopic[]
  currentId: number | null
  // Ya hechos en esta sesión
  studied: number[]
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
          <h3 className="text-lg font-headline font-bold text-on-surface">{studied.length > 0 ? '¿Qué tema estudias ahora?' : '¿Qué tema vas a estudiar?'}</h3>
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
                {studied.includes(Number(t.topic_id)) && <span className="mr-2 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">Hecho en esta sesión</span>}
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
