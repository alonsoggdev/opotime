import { useEffect, useRef, useState } from 'react'
import type { DailyStudySession } from '../store/appStore'
import { useAppStore } from '../store/appStore'
import { useCreateSessionTest, useDailySession } from '../hooks/useDailySession'
import { useCreateDayTest } from '../hooks/useStudyPlan'
import { useCreateReview, useEndSession } from '../hooks/useStudySession'
import { formatCountdown, formatElapsed, useSessionClock } from '../hooks/useSessionClock'
import { navigate, usePathname } from '../navigation'
import { formatMinutes } from '../utils/examFormat'
import { focusBlock, focusStages, isBlockDone } from '../utils/focusStages'
import type { FocusStage } from '../utils/focusStages'
import { openTestInApp } from '../utils/practice'
import { SessionClock } from './SessionClock'
import { PhaseSpotlight } from './PhaseSpotlight'
import { RatingModal } from './RatingModal'
import { TodayTopicsModal } from './TodayTopicsModal'

// Pantallas donde se trabaja: el temporizador empieza plegado para no tapar el test ni los apuntes
const WORK_PATHS = ['/tests', '/notes', '/practica']

const outlineButton = 'w-full py-2 rounded-xl font-bold text-sm border-2 transition-all active:scale-95 disabled:opacity-60'

// Modo concentración de la sesión de hoy: un solo reloj que lleva de una tarea a la siguiente
export function FocusTimer({ session, onEnd }: { session: DailyStudySession; onEnd: (savedMinutes: number | null) => void }) {
  const { finishDailyStage } = useAppStore()
  const pathname = usePathname()
  const { data: today, error: loadError } = useDailySession()
  const createTest = useCreateSessionTest()
  const createDayTest = useCreateDayTest()
  const createReview = useCreateReview()
  const endSession = useEndSession()
  const [rating, setRating] = useState(false)
  const [editingTopics, setEditingTopics] = useState(false)
  // Plegado elegido a mano: vale hasta cambiar de pantalla
  const [folding, setFolding] = useState<{ path: string; compact: boolean } | null>(null)
  const compact = folding?.path === pathname ? folding.compact : WORK_PATHS.includes(pathname)

  const clock = useSessionClock(session, rating)
  const panelRef = useRef<HTMLDivElement>(null)
  const { elapsed, pomodoro, isBreak, banner, skipBreak, startBreak } = clock

  // Se quedó abierta de otro día: ya no hay tareas que seguir, solo guardar el tiempo o descartarla
  const stale = today !== undefined && today.date !== session.daily.date
  const stages = today && !stale ? focusStages(today, session.daily.done) : []
  const stage: FocusStage | undefined = stages[0]
  const complete = today !== undefined && !stale && stage === undefined

  // Al terminar un bloque (el repaso, un tema con su test…) antes de que acabe el periodo de trabajo, toca descansar
  const previous = useRef<{ key: string; block: string } | null>(null)
  const skippedKey = useRef<string | null>(null)
  useEffect(() => {
    if (!today) return
    const last = previous.current
    previous.current = stage ? { key: stage.key, block: focusBlock(today, stage) } : null
    if (last && previous.current && last.block !== previous.current.block
      && last.key !== skippedKey.current && isBlockDone(today, last.block, session.daily.done)) startBreak()
  }, [stage?.key]) // eslint-disable-line react-hooks/exhaustive-deps

  const starting = createTest.isPending || createDayTest.isPending
  const error = createTest.error ?? createDayTest.error ?? createReview.error ?? endSession.error ?? loadError

  const heading = stale ? 'Sesión de otro día' : complete ? 'Sesión completa' : stage ? `Paso ${stage.step} de 3` : 'Sesión de hoy'
  const title = stale ? 'Se quedó abierta: guarda el tiempo o descártala'
    : complete ? 'Has terminado todo lo de hoy'
      : stage?.title ?? (loadError ? 'No se ha podido cargar' : 'Cargando…')

  // Leyendo los apuntes de este tema (no los del anterior, que pueden seguir abiertos)
  const readingTopic = stage?.kind === 'topic' && pathname === '/notes'
    && new URLSearchParams(window.location.search).get('topic') === String(stage.topic.topic_id)

  function finish() {
    endSession.mutate(session.sessionId, {
      onSuccess: ({ session: saved }) => {
        onEnd(Number(saved.duration_minutes ?? 0))
      },
    })
  }

  function discard() {
    if (window.confirm('¿Descartar la sesión? No se guardará el tiempo. Los tests hechos se mantienen.')) onEnd(null)
  }

  function finishTopic() {
    if (stage?.kind !== 'topic') return
    if (stage.rate) setRating(true)
    else finishDailyStage(stage.key)
  }

  // Botón principal de la tarea actual (null: ya se está haciendo en esta pantalla)
  function primaryAction(): { label: string; run: () => void } | null {
    if (stale || complete) return { label: 'Terminar y guardar', run: finish }
    if (!stage) return null
    switch (stage.kind) {
      case 'review':
      case 'closing':
      case 'topic_test':
      case 'day_test': {
        const { kind, openTestId } = stage
        const target = stage.kind === 'topic_test' ? { topicId: stage.topicId } : stage.kind === 'review' ? 'review' : 'closing'
        if (openTestId !== null) {
          return pathname === '/tests' ? null : { label: 'Continuar test', run: () => openTestInApp(openTestId) }
        }
        const onSuccess = (test: { test_id: number }) => openTestInApp(test.test_id)
        return {
          label: kind === 'review' ? 'Empezar repaso' : 'Hacer el test',
          run: () => kind === 'day_test' ? createDayTest.mutate(session.daily.date, { onSuccess }) : createTest.mutate(target, { onSuccess }),
        }
      }
      case 'practice':
        return pathname === '/practica' ? null : { label: 'Ir a Práctica', run: () => navigate('/practica') }
      case 'topic':
        return readingTopic
          ? { label: 'He terminado', run: finishTopic }
          : { label: 'Abrir apuntes', run: () => navigate(`/notes?topic=${stage.topic.topic_id}`) }
      case 'mistakes':
        return { label: 'Revisar fallos', run: () => { openTestInApp(stage.testId); finishDailyStage(stage.key) } }
    }
  }

  const action = primaryAction()
  const busy = starting || endSession.isPending
  const actionButton = action && (
    <button
      type="button"
      onClick={action.run}
      disabled={busy}
      className={`signature-gradient text-on-primary font-bold rounded-xl transition-all active:scale-95 disabled:opacity-60 ${compact ? 'px-3 py-2 text-xs shrink-0' : 'w-full py-2.5 text-sm'}`}
    >
      {starting ? 'Preparando…' : endSession.isPending ? 'Guardando…' : action.label}
    </button>
  )

  return (
    <>
      <div ref={panelRef} id="study-timer" role="region" aria-label="Modo concentración" className={`fixed bottom-4 left-4 right-4 md:left-auto md:right-6 md:bottom-6 z-40 ${compact ? 'md:w-[26rem]' : 'md:w-80'}`}>
        <div className={`bg-surface-container-lowest rounded-2xl shadow-2xl shadow-on-surface/10 border overflow-hidden transition-colors ${isBreak ? 'border-tertiary/30' : 'border-outline-variant/50'}`}>
          <div className={`h-1 transition-colors ${isBreak ? 'bg-tertiary' : 'signature-gradient'}`} />

          {banner && (
            <div role="status" className={`px-4 py-2 text-xs font-semibold text-center ${isBreak ? 'bg-tertiary/10 text-tertiary' : 'bg-primary/10 text-primary'}`}>
              {banner}
            </div>
          )}

          {compact ? (
            <div className="flex items-center gap-3 px-3 py-2.5">
              <span className={`text-lg font-black font-headline tabular-nums shrink-0 ${isBreak ? 'text-tertiary' : 'text-on-surface'}`}>
                {pomodoro ? formatCountdown(pomodoro.secondsLeft) : formatElapsed(elapsed)}
              </span>
              <div className="flex-1 min-w-0">
                <p className="text-[11px] font-bold text-on-surface-variant truncate">{isBreak ? pomodoro?.phase.label : heading}</p>
                <p className="text-xs font-semibold text-on-surface truncate">{title}</p>
              </div>
              {isBreak
                ? <button type="button" onClick={skipBreak} className="shrink-0 px-3 py-2 rounded-xl border-2 border-tertiary text-tertiary text-xs font-bold hover:bg-tertiary/5 active:scale-95 transition-all">Saltar descanso</button>
                : actionButton}
              <button
                type="button"
                onClick={() => setFolding({ path: pathname, compact: false })}
                aria-label="Desplegar el temporizador"
                className="shrink-0 flex text-on-surface-variant hover:text-on-surface"
              >
                <span className="material-symbols-outlined">expand_less</span>
              </button>
            </div>
          ) : (
            <div className="p-4">
              <div className="flex items-start gap-2 mb-4">
                <div className="flex-1 min-w-0">
                  <p className="text-xs font-bold text-on-surface-variant mb-0.5">
                    {heading}{stage?.minutes ? ` · ~${formatMinutes(stage.minutes)}` : ''}
                  </p>
                  <p className="text-sm font-semibold text-on-surface line-clamp-2">{title}</p>
                </div>
                <button type="button" onClick={() => setFolding({ path: pathname, compact: true })} aria-label="Plegar el temporizador" className="flex text-on-surface-variant hover:text-on-surface">
                  <span className="material-symbols-outlined text-xl">expand_more</span>
                </button>
                <button type="button" onClick={discard} aria-label="Descartar la sesión" title="Descartar la sesión" className="flex text-on-surface-variant hover:text-on-surface">
                  <span className="material-symbols-outlined text-xl">close</span>
                </button>
              </div>

              <SessionClock clock={clock} />

              <div className="space-y-2">
                {isBreak && (
                  <button type="button" onClick={skipBreak} className={`${outlineButton} border-tertiary text-tertiary hover:bg-tertiary/5`}>Saltar descanso</button>
                )}
                {actionButton}
                {stage?.kind === 'topic' && !readingTopic && (
                  <button type="button" onClick={finishTopic} className={`${outlineButton} border-primary text-primary hover:bg-primary/5`}>
                    {stage.rate ? 'He terminado: ponerme nota' : 'He terminado de estudiarlo'}
                  </button>
                )}
                {!stale && today && (
                  <button type="button" onClick={() => setEditingTopics(true)} className={`${outlineButton} border-outline-variant text-on-surface hover:bg-surface-container`}>
                    Añadir o quitar temas
                  </button>
                )}
                {!complete && !stale && (
                  <div className="flex justify-between pt-1 text-xs font-semibold text-on-surface-variant">
                    {stage
                      ? <button type="button" onClick={() => { skippedKey.current = stage.key; finishDailyStage(stage.key) }} className="hover:text-on-surface hover:underline">Saltar esta tarea</button>
                      : <span />}
                    <button type="button" onClick={finish} disabled={busy} className="hover:text-on-surface hover:underline disabled:opacity-60">Terminar sesión</button>
                  </div>
                )}
              </div>
            </div>
          )}

          {error && <p role="alert" className="px-4 pb-3 text-xs text-error">{error.message}</p>}
        </div>
      </div>

      {clock.spotlight !== null && <PhaseSpotlight key={clock.spotlight} clock={clock} panelRef={panelRef} />}
      {editingTopics && <TodayTopicsModal onClose={() => setEditingTopics(false)} />}
      {rating && stage?.kind === 'topic' && (
        <RatingModal
          key={stage.key}
          topicTitle={stage.topic.title}
          topicNumber={stage.topic.number}
          sessionId={session.sessionId}
          // Sin session_id: la nota no cierra la sesión, que sigue con la tarea siguiente
          onSubmit={(score) => createReview.mutate(
            { topic_id: stage.topic.topic_id, performance_score: score },
            { onSuccess: () => { finishDailyStage(stage.key); setRating(false) } },
          )}
          isSubmitting={createReview.isPending}
        />
      )}
    </>
  )
}
