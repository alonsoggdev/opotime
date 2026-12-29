import { useState } from 'react'
import type { ReactNode } from 'react'
import type { UserTopic } from '../types'
import type { DailySession as Session, SessionTestTarget, SessionTopic, StudyTopic } from '../services/dailySession'
import { useCreateSessionTest, useSetSessionTopics, useUpdateSessionPreference } from '../hooks/useDailySession'
import { useCreateDayTest } from '../hooks/useStudyPlan'
import type { DayActivity } from '../services/studyPlan'
import { DAY_TYPE_STYLE } from '../utils/calendarStyles'
import { formatMinutes } from '../utils/examFormat'
import { openTestInApp } from '../utils/practice'
import { focusStages, mistakesOrigin } from '../utils/focusStages'
import type { ActiveSession } from '../store/appStore'
import { navigate } from '../navigation'
import { ForgettingCurve } from './ForgettingCurve'
import { ReviewTestModal } from './ReviewTestModal'
import { TodayTopicsModal } from './TodayTopicsModal'
import { sessionTopicIds } from '../utils/sessionTopics'

const MINUTE_OPTIONS = [30, 60, 90, 120, 180, 240]

const primaryButton = 'signature-gradient text-on-primary font-bold px-6 py-3 rounded-xl text-sm active:scale-95 transition-all hover:scale-[1.02] disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none'
const secondaryButton = 'border border-primary/40 text-primary font-bold px-4 py-2.5 rounded-xl text-sm hover:bg-primary/5 active:scale-95 transition-all disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none'
const iconButton = 'flex p-2 rounded-xl text-on-surface-variant hover:bg-surface-container hover:text-on-surface active:scale-95 transition-all disabled:opacity-40'
const chipButton = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold active:scale-[0.97] transition-all disabled:opacity-40 disabled:cursor-not-allowed'

function plural(n: number, one: string, many: string): string {
  return `${n} ${n === 1 ? one : many}`
}

// ── Paso de la sesión ────────────────────────────────────────────────────────

function Step({ number, title, meta, done, current, children }: { number: number; title: string; meta?: string; done: boolean; current: boolean; children: ReactNode }) {
  return (
    <li aria-current={current ? 'step' : undefined} className={`bg-surface-container-lowest rounded-xl p-5 sm:p-6 ${current ? 'ring-2 ring-primary' : ''}`}>
      <div className="flex items-center gap-3 mb-3">
        <span className={`w-8 h-8 shrink-0 rounded-full flex items-center justify-center text-sm font-black ${done ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950' : 'bg-primary/10 text-primary'}`}>
          {done ? <span className="material-symbols-outlined text-lg" aria-label="Hecho">check</span> : number}
        </span>
        <h4 className="text-lg font-bold font-headline text-on-surface flex-1 min-w-0">{title}</h4>
        {meta && !done && <span className="text-xs font-semibold text-on-surface-variant shrink-0">{meta}</span>}
      </div>
      <div className="sm:pl-11 space-y-4">{children}</div>
    </li>
  )
}

function TopicRow({ topic, userTopic, studied, showBlock, isNew, hasNotes, studyingTopicId, studying, onStudy, onReplace, onRemove, children }: {
  topic: SessionTopic
  userTopic: UserTopic | undefined
  studied: boolean
  showBlock: boolean
  isNew: boolean
  hasNotes?: boolean
  studyingTopicId: number | null
  // Hay una sesión en curso: no se puede empezar otra
  studying: boolean
  onStudy: (topic: UserTopic) => void
  // Cambiarlo por otro o quitarlo de hoy (solo los temas del día sin estudiar)
  onReplace?: () => void
  onRemove?: () => void
  children?: ReactNode
}) {
  return (
    <div className="border-l-4 border-primary/30 pl-4 py-1">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="font-bold text-on-surface">
            {studied && <span className="material-symbols-outlined text-base text-emerald-600 dark:text-emerald-400 align-text-bottom mr-1" title="Estudiado hoy">check_circle</span>}
            Tema {topic.number}: {topic.title}
          </p>
          <p className="text-xs text-on-surface-variant mt-0.5">
            {[
              showBlock ? topic.block : null,
              topic.days_overdue > 0 ? plural(topic.days_overdue, 'día de retraso', 'días de retraso') : null,
              topic.available_questions === 0 ? 'sin preguntas en tu banco' : topic.self_rated ? 'pocas preguntas para un test' : null,
            ].filter(Boolean).join(' · ')}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2 shrink-0">
          {hasNotes !== undefined && (
            <button type="button" onClick={() => navigate(`/notes?topic=${topic.topic_id}`)} className={secondaryButton}>
              {hasNotes ? 'Abrir apuntes' : 'Escribir apuntes'}
            </button>
          )}
          {children}
          {!studied && userTopic && (
            <button type="button" onClick={() => onStudy(userTopic)} disabled={studying} className={primaryButton}>
              {studyingTopicId === topic.topic_id ? 'Estudiando' : 'Estudiar'}
            </button>
          )}
          {!studied && onReplace && (
            <button type="button" onClick={onReplace} aria-label={`Cambiar el tema ${topic.number} por otro`} title="Cambiar por otro tema" className={iconButton}>
              <span className="material-symbols-outlined text-xl">swap_horiz</span>
            </button>
          )}
          {!studied && onRemove && (
            <button type="button" onClick={onRemove} aria-label={`Quitar el tema ${topic.number} de hoy`} title="Quitar de hoy" className={iconButton}>
              <span className="material-symbols-outlined text-xl">close</span>
            </button>
          )}
        </div>
      </div>
      {!isNew && <div className="mt-2"><ForgettingCurve topicId={topic.topic_id} collapsible compact /></div>}
    </div>
  )
}

// ── Minutos disponibles hoy ──────────────────────────────────────────────────

function MinutesPicker({ session }: { session: Session }) {
  const update = useUpdateSessionPreference()
  const { available, source } = session.minutes
  const options = available !== null && !MINUTE_OPTIONS.includes(available)
    ? [...MINUTE_OPTIONS, available].sort((a, b) => a - b)
    : MINUTE_OPTIONS

  return (
    <label className="inline-flex items-center gap-2 text-xs font-semibold text-on-surface-variant">
      <span className="material-symbols-outlined text-base">schedule</span>
      Hoy tengo
      <select
        value={available ?? ''}
        disabled={update.isPending}
        onChange={(e) => update.mutate({
          key: 'study_minutes_today',
          // Sin minutos: vuelve al tiempo habitual de Ajustes
          value: JSON.stringify({ date: session.date, minutes: e.target.value === '' ? 0 : Number(e.target.value) }),
        })}
        className="bg-surface border border-outline-variant rounded-lg px-2 py-1.5 text-xs font-bold text-on-surface"
      >
        <option value="">{source === 'today' ? 'el tiempo habitual' : 'sin indicar'}</option>
        {options.map((m) => <option key={m} value={m}>{formatMinutes(m)}</option>)}
      </select>
    </label>
  )
}

// ── Paso 1: repaso ───────────────────────────────────────────────────────────

function ReviewStep({ session, current, onStart, isStarting, row }: {
  session: Session
  current: boolean
  onStart: () => void
  isStarting: boolean
  row: (topic: SessionTopic & { studied: boolean }) => ReactNode
}) {
  const { review, manual_reviews: manual, minutes } = session
  const finished = review.status === 'done' || review.status === 'none'
  const last = review.completed[0]

  return (
    <Step
      number={1}
      current={current}
      title="Repaso mixto"
      meta={finished ? undefined : `~${formatMinutes(minutes.review)}`}
      done={finished && manual.every((t) => t.studied) && (review.status === 'done' || manual.length > 0)}
    >
      {review.status === 'none' && manual.length === 0 && (
        <p className="text-sm text-on-surface-variant">Hoy no te toca repasar nada: ningún tema vence y no hay fallos que repetir.</p>
      )}
      {last && (
        <p className="text-sm text-on-surface">
          Repaso hecho: <strong>{last.correct} de {last.question_count}</strong> bien.{' '}
          <button type="button" onClick={() => openTestInApp(last.test_id)} className="font-semibold text-primary hover:underline">Ver corrección</button>
        </p>
      )}
      {!finished && (
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="min-w-0">
            <p className="text-sm text-on-surface">
              <strong>{plural(review.question_count, 'pregunta', 'preguntas')}</strong> en un solo test
              {review.status === 'pending' && review.topics.length > 0 && ` de ${plural(review.topics.length, 'tema', 'temas')}, los más atrasados primero`}
              {review.status === 'pending' && review.failed_questions > 0 && `. ${plural(review.failed_questions, 'es un fallo que toca repetir', 'son fallos que toca repetir')}`}.
            </p>
            {review.status === 'pending' && review.topics.length > 0 && (
              <ul className="flex flex-wrap gap-1.5 mt-2">
                {review.topics.map((t) => (
                  <li key={t.topic_id} title={t.title} className="px-2.5 py-1 rounded-full bg-secondary-container text-on-secondary-container text-xs font-semibold">
                    T{t.number}{t.days_overdue > 0 ? ` · ${t.days_overdue} d` : ''}
                  </li>
                ))}
              </ul>
            )}
          </div>
          <button type="button" onClick={onStart} disabled={isStarting} className={`${primaryButton} shrink-0 self-start sm:self-center`}>
            {isStarting ? 'Preparando…' : review.status === 'in_progress' ? 'Continuar repaso' : 'Empezar repaso'}
          </button>
        </div>
      )}
      {review.status === 'pending' && review.deferred > 0 && (
        <p className="text-xs text-on-surface-variant">
          {plural(review.deferred, 'tema más espera', 'temas más esperan')} repaso: {review.deferred === 1 ? 'saldrá' : 'saldrán'} en los próximos días.
        </p>
      )}
      {review.status === 'done' && review.question_count > 0 && (
        <button type="button" onClick={onStart} disabled={isStarting} className={secondaryButton}>
          {isStarting ? 'Preparando…' : `¿Tienes más tiempo? Otro repaso (${review.question_count})`}
        </button>
      )}
      {manual.length > 0 && (
        <div className="space-y-3">
          <p className="text-xs text-on-surface-variant">Sin preguntas para un test: repásalos con tus apuntes y ponte nota.</p>
          {manual.map(row)}
        </div>
      )}
    </Step>
  )
}

// ── Paso 2: lo del día ───────────────────────────────────────────────────────

// Una de las cosas que toca hoy en el calendario, aparte de los temas. extra: acompaña al tipo principal del día
function CalendarTask({ session, activity, extra = false }: { session: Session; activity: DayActivity; extra?: boolean }) {
  const createTest = useCreateDayTest()
  const day = session.calendar
  if (day === null) return null
  const done = activity.done
  const openId = activity.test?.test_attempt_id
  const topics = extra ? [] : session.review_topics
  // El test que mezcla los temas va después de repasar cada uno
  const left = topics.filter((t) => !t.studied || (t.test !== null && t.test.status !== 'done')).length

  function start() {
    if (day === null) return
    if (openId && !done) openTestInApp(openId)
    else createTest.mutate({ date: day.date, type: activity.type }, { onSuccess: (test) => openTestInApp(test.test_id) })
  }

  return (
    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div className="min-w-0 text-sm text-on-surface">
        {day.activities.length > 1 && (
          <p className="font-bold flex items-center gap-1.5">
            <span className={`material-symbols-outlined text-base ${done ? 'text-emerald-600 dark:text-emerald-400' : 'text-on-surface-variant'}`} title={done ? 'Hecho' : undefined}>
              {done ? 'check_circle' : DAY_TYPE_STYLE[activity.type].icon}
            </span>
            {activity.label}
          </p>
        )}
        <p>
          {activity.blocks.length > 0 && <strong>{activity.blocks.map((b) => b.name).join(', ')}. </strong>}
          {topics.length > 1 && <strong>Test final con todos los temas. </strong>}
          {!extra && day.topics.length > 0 && `Temas ${day.topics.map((t) => t.number).join(', ')}. `}
          {activity.question_count && plural(activity.question_count, 'pregunta', 'preguntas') + '.'}
        </p>
        {!done && left > 0 && topics.length > 1 && (
          <p className="text-on-surface-variant mt-1">Hazlo al acabar los temas: {left === 1 ? 'te queda 1' : `te quedan ${left}`}.</p>
        )}
        {createTest.error && <p className="text-error mt-1">{createTest.error.message}</p>}
      </div>
      {!done && activity.test && (
        <button type="button" onClick={start} disabled={createTest.isPending} className={`${left > 0 ? secondaryButton : primaryButton} shrink-0 self-start sm:self-center`}>
          {createTest.isPending ? 'Preparando…' : openId ? 'Continuar test' : 'Hacer el test'}
        </button>
      )}
      {!done && activity.type === 'caso_practico' && (
        <button type="button" onClick={() => navigate('/practica')} className={`${primaryButton} shrink-0 self-start sm:self-center`}>Ir a Práctica</button>
      )}
    </div>
  )
}

// ── Paso 3: cierre ───────────────────────────────────────────────────────────

function ClosingStep({ session, current, onStart, isStarting }: { session: Session; current: boolean; onStart: () => void; isStarting: boolean }) {
  const { closing, mistakes, minutes } = session
  const pending = closing !== null && closing.status !== 'done'

  return (
    <Step number={3} current={current} title="Cierre" meta={pending ? `~${formatMinutes(minutes.closing)}` : undefined} done={closing?.status === 'done'}>
      {pending && (
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <p className="text-sm text-on-surface">
            Test de {plural(closing.question_count, 'pregunta', 'preguntas')}{' '}
            {closing.topic_ids.length > 1
              ? `que mezcla los ${closing.topic_ids.length} temas de hoy. La nota de cada uno es la mejor entre este y su propio test.`
              : `de lo que has estudiado hoy. Su nota decide cuándo vuelves a verlo${(session.calendar?.activities.length ?? 0) > 1 ? '' : ' y marca el día como hecho'}.`}
          </p>
          <button type="button" onClick={onStart} disabled={isStarting} className={`${primaryButton} shrink-0 self-start sm:self-center`}>
            {isStarting ? 'Preparando…' : closing.status === 'in_progress' ? 'Continuar test' : 'Hacer el test'}
          </button>
        </div>
      )}
      {closing?.status === 'done' && <p className="text-sm text-on-surface">Test de cierre hecho.</p>}
      {mistakes.count > 0 ? (
        <div className="text-sm text-on-surface">
          <p>Hoy has fallado o dejado en blanco {plural(mistakes.count, 'pregunta', 'preguntas')}. Mira por qué: volverán a salir mañana y, si las aciertas, a los 3, 7 y 21 días.</p>
          <div className="flex flex-wrap gap-2 mt-2">
            {mistakes.tests.map((t) => (
              <button key={t.test_id} type="button" onClick={() => openTestInApp(t.test_id)} className={secondaryButton}>
                Revisar {plural(t.count, 'fallo', 'fallos')}{mistakesOrigin(t)}
              </button>
            ))}
          </div>
        </div>
      ) : !pending && <p className="text-sm text-on-surface-variant">Cuando hagas un test, aquí verás los fallos que revisar.</p>}
    </Step>
  )
}

// ── Sesión ───────────────────────────────────────────────────────────────────

export function DailySession({ session, topics, studyByBlocks, activeSession, onStudy, onFocus, onFree, onOpenAcademia, adminAction }: {
  session: Session
  topics: UserTopic[]
  studyByBlocks: boolean
  activeSession: ActiveSession | null
  onStudy: (topic: UserTopic) => void
  // Empieza la sesión entera en modo concentración
  onFocus: () => void
  // Empieza una sesión libre, con la de hoy ya hecha
  onFree: () => void
  onOpenAcademia: () => void
  adminAction?: ReactNode
}) {
  const createTest = useCreateSessionTest()
  const setTopics = useSetSessionTopics()
  // Editor de los temas de hoy: abierto entero o solo para cambiar uno
  const [editing, setEditing] = useState<{ replaceId?: number } | null>(null)
  const [reviewing, setReviewing] = useState<UserTopic | null>(null)
  const byId = new Map(topics.map((t) => [Number(t.topic_id), t]))
  const day = session.calendar
  const task = day !== null && !session.rest && day.type !== 'nuevo'
  const mainTask = task ? day.activities.find((a) => a.type === day.type) : undefined
  // Lo demás que junta el día. Un repaso sin test propio se hace con sus temas
  const extraTasks = session.rest ? [] : (day?.activities ?? []).filter((a) => a.type !== day?.type && (a.test !== null || a.type === 'caso_practico'))
  const starting = createTest.isPending ? createTest.variables : null

  // Tareas pendientes; en modo concentración, la primera es la que se está haciendo
  const focused = activeSession?.daily?.date === session.date
  const stages = focusStages(session, focused && activeSession?.daily ? activeSession.daily.done : [])
  const stage = focused ? stages[0] : undefined
  const studyingTopicId = activeSession === null ? null
    : activeSession.daily ? (stage?.kind === 'topic' ? stage.topic.topic_id : null)
      : activeSession.free ? activeSession.free.topicId : activeSession.topicId

  const start = (target: SessionTestTarget, openId: number | null) => {
    if (openId !== null) openTestInApp(openId)
    else createTest.mutate(target, { onSuccess: (test) => openTestInApp(test.test_id) })
  }

  const row = (topic: (SessionTopic & { studied: boolean }) | StudyTopic, isNew = false, extra = false) => {
    const editable = (isNew || extra) && !setTopics.isPending
    const userTopic = byId.get(topic.topic_id)
    const test = 'test' in topic ? topic.test : null
    const preparing = typeof starting === 'object' && starting?.topicId === topic.topic_id
    return (
      <TopicRow
        key={topic.topic_id}
        topic={topic}
        userTopic={userTopic}
        studied={topic.studied}
        showBlock={studyByBlocks}
        isNew={isNew}
        hasNotes={'has_notes' in topic ? topic.has_notes : undefined}
        studyingTopicId={studyingTopicId}
        studying={activeSession !== null}
        onStudy={onStudy}
        onReplace={editable ? () => setEditing({ replaceId: topic.topic_id }) : undefined}
        onRemove={editable ? () => setTopics.mutate(sessionTopicIds(session).filter((id) => id !== topic.topic_id)) : undefined}
      >
        {test && test.status !== 'done' && (
          <button type="button" onClick={() => start({ topicId: topic.topic_id }, test.open_test_id)} disabled={createTest.isPending} className={secondaryButton}>
            {preparing ? 'Preparando…' : test.status === 'in_progress' ? 'Continuar test' : `Test (${test.question_count})`}
          </button>
        )}
        {extra && !test && userTopic && topic.available_questions > 0 && (
          <button type="button" onClick={() => setReviewing(userTopic)} className={secondaryButton}>Test</button>
        )}
      </TopicRow>
    )
  }

  // Temas de repaso del día; si también hay nuevos, el test que los mezcla todos es el de cierre
  const mixed = !task && session.review_topics.length > 0
  const reviewsDone = session.review_topics.every((t) => t.studied && (t.test === null || t.test.status === 'done'))
  const reviewList = session.review_topics.length > 0 && (
    <>
      <p className="text-sm text-on-surface-variant">
        Tema a tema: relee sus apuntes con calma y haz su test.{task && session.review_topics.length > 1 && ' Al final, un test los mezcla todos.'}
      </p>
      {session.review_topics.map((t) => row(t))}
    </>
  )

  return (
    <section className="mb-12" aria-label="Sesión de hoy">
      <div className="flex items-center gap-x-4 gap-y-3 mb-4 flex-wrap">
        <h3 className="text-2xl font-bold font-headline text-on-surface">Sesión de hoy</h3>
        {day && (
          <button
            type="button"
            onClick={() => navigate(`/calendario?date=${day.date}`)}
            className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-bold hover:brightness-95 ${DAY_TYPE_STYLE[day.type].cell}`}
          >
            <span className="material-symbols-outlined text-sm">{DAY_TYPE_STYLE[day.type].icon}</span>
            {day.label}
          </button>
        )}
        <div className="sm:ml-auto"><MinutesPicker session={session} /></div>
      </div>

      {!session.done && stages.length > 0 && !focused && (
        <div className="mb-4 flex flex-col sm:flex-row sm:items-center gap-4 rounded-xl bg-secondary-container text-on-secondary-container px-5 py-4">
          <span className="material-symbols-outlined text-2xl hidden sm:block">self_improvement</span>
          <p className="flex-1 text-sm">
            <strong>Modo concentración.</strong> Un solo temporizador, con pomodoro si quieres, que te lleva de un paso al siguiente.
          </p>
          <button type="button" onClick={onFocus} disabled={activeSession !== null} className={`${primaryButton} shrink-0 self-start sm:self-center`}>
            Empezar sesión
          </button>
        </div>
      )}
      {session.done && (
        <div className="mb-4 flex items-center gap-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-200 px-5 py-4">
          <span className="material-symbols-outlined text-2xl">task_alt</span>
          <p className="text-sm font-semibold">Sesión completa. Lo de hoy está hecho.</p>
        </div>
      )}
      {session.rest && day && (
        <p className="mb-4 rounded-xl bg-surface-container-low px-5 py-4 text-sm text-on-surface">
          {day.type === 'examen' ? 'Hoy es el examen. Mucha suerte.' : 'Hoy toca descansar. Si te apetece, puedes adelantar el repaso.'}
        </p>
      )}
      {(session.done || (session.rest && day?.type !== 'examen')) && (
        <div className="mb-4 flex flex-col sm:flex-row sm:items-center gap-4 rounded-xl bg-secondary-container text-on-secondary-container px-5 py-4">
          <span className="material-symbols-outlined text-2xl hidden sm:block">all_inclusive</span>
          <p className="flex-1 text-sm">
            <strong>Sesión libre.</strong> ¿Quieres seguir? Estudia los temas que elijas, con modo concentración si quieres. Cuenta para tu progreso y tu tiempo de estudio.
          </p>
          <button type="button" onClick={onFree} disabled={activeSession !== null} className={`${primaryButton} shrink-0 self-start sm:self-center`}>
            {activeSession?.free ? 'En marcha' : 'Empezar sesión libre'}
          </button>
        </div>
      )}
      {(createTest.error ?? setTopics.error) && (
        <p className="mb-4 text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">{(createTest.error ?? setTopics.error)?.message}</p>
      )}

      <ol className="space-y-3">
        <ReviewStep session={session} current={stage?.step === 1} onStart={() => start('review', session.review.open_test_id)} isStarting={starting === 'review'} row={(t) => row(t)} />

        {(!session.rest || session.extra_topics.length > 0) && (
          <Step
            number={2}
            current={stage?.step === 2}
            title={task || extraTasks.length > 0 ? day?.label ?? '' : mixed ? 'Temas nuevos y repaso' : session.new_topics.length + session.extra_topics.length > 1 ? 'Temas de hoy' : 'Tema nuevo'}
            meta={session.minutes.new_topics ? `~${formatMinutes(session.minutes.new_topics)}` : undefined}
            done={task ? day.status === 'done' && reviewsDone : session.new_topics.length > 0 && reviewsDone && session.new_topics.every((t) => t.studied) && extraTasks.every((a) => a.done)}
          >
            {task && reviewList}
            {mainTask && <CalendarTask session={session} activity={mainTask} />}
            {[...session.new_topics, ...session.extra_topics].some((t) => t.test !== null) && (
              <p className="text-sm text-on-surface-variant">Al terminar cada tema, haz su test: de ahí sale su nota. En el cierre los repasas todos juntos.</p>
            )}
            {mixed && <p className="text-xs font-semibold text-on-surface-variant">{session.new_topics.length === 1 ? 'Tema nuevo' : 'Temas nuevos'}</p>}
            {session.new_topics.map((t) => row(t, true))}
            {mixed && (
              <>
                <p className="text-xs font-semibold text-on-surface-variant">Repaso</p>
                {reviewList}
              </>
            )}
            {!task && !session.rest && extraTasks.length === 0 && session.new_topics.length === 0 && (
              <p className="text-sm text-on-surface-variant">Hoy no tienes tema nuevo. Si te apetece, añade uno.</p>
            )}
            {extraTasks.map((a) => <CalendarTask key={a.type} session={session} activity={a} extra />)}
            {session.extra_topics.length > 0 && (
              <>
                <p className="text-xs font-semibold text-on-surface-variant">Añadidos por ti</p>
                {session.extra_topics.map((t) => row(t, false, true))}
              </>
            )}
          </Step>
        )}

        {(!session.rest || session.closing !== null || session.mistakes.count > 0) && (
          <ClosingStep session={session} current={stage?.step === 3} onStart={() => start('closing', session.closing?.open_test_id ?? null)} isStarting={starting === 'closing'} />
        )}
      </ol>

      <div className="flex flex-wrap gap-2 mt-4">
        <button type="button" onClick={() => setEditing({})} className={`${chipButton} bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest`}>
          <span className="material-symbols-outlined text-sm">edit</span>
          Añadir o quitar temas
        </button>
        <button type="button" onClick={onOpenAcademia} className={`${chipButton} bg-secondary-container text-on-secondary-container hover:bg-secondary/20`}>
          <span className="material-symbols-outlined text-sm">school</span>
          Vistos en la academia
        </button>
        {adminAction}
      </div>

      {editing && <TodayTopicsModal replaceId={editing.replaceId} onClose={() => setEditing(null)} />}
      {reviewing && <ReviewTestModal topic={reviewing} onClose={() => setReviewing(null)} />}
    </section>
  )
}
