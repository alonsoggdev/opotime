import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useExams } from '../hooks/useExams'
import { useTopics } from '../hooks/useTopics'
import { useQuestions, useUpdateQuestion } from '../hooks/useQuestions'
import { useAppStore } from '../store/appStore'
import { useTestResultStore } from '../store/testResultStore'
import { useTests, useAvailableQuestions, useCreateTest, useCompleteTest, useDeleteTest } from '../hooks/useTests'
import { useSendFailuresToNotes } from '../hooks/useNotes'
import { fetchTest } from '../services/tests'
import { QuestionBank, QuestionLinkChip } from '../components/QuestionBank'
import { TopicPicker } from '../components/TopicPicker'
import { Countdown } from './MockExams'
import { ExamSelector } from '../components/ExamSelector'
import { OppyTestCard } from '../components/Oppy'
import { blocksFromTopics, hasTest, parseDistribution, penaltyLabel, toNumber } from '../utils/examFormat'
import { navigate } from '../navigation'
import { PASS_SCORE } from '../utils/scoreScale'
import type { AccuracyStat, TestAttempt, TestBlockGroup, TestDetail, TestMode, TestQuestion, TestStats, UserTopic } from '../types'

const LETTERS = 'abcdefghij'

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatScore(score: number | string | null): string {
  return (toNumber(score) ?? 0).toLocaleString('es-ES', { maximumFractionDigits: 2 })
}

function formatDate(dateStr: string): string {
  return new Intl.DateTimeFormat('es-ES', {
    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
  }).format(new Date(dateStr.replace(' ', 'T')))
}

function pct(stat: AccuracyStat): number {
  return stat.total > 0 ? Math.round((stat.correct / stat.total) * 100) : 0
}

function scoreColor(score: number | string | null): string {
  const n = toNumber(score) ?? 0
  if (n >= 7) return 'text-primary'
  if (n >= 5) return 'text-secondary'
  return 'text-error'
}

const MODE_LABEL: Record<TestMode, string> = {
  exam: 'Como el examen real',
  full: 'Todo el temario',
  topics: 'Temas elegidos',
  failed: 'Falladas',
  review: 'Falladas + por olvidar',
  daily: 'Repaso mixto',
  custom: 'Preguntas elegidas',
}

// Respuestas y fin del temporizador de un test en curso: se guardan en el navegador
// para poder retomarlo si se recarga la página.
function storageKey(testId: number) {
  return `test_progress_${testId}`
}

type OptionMap = Record<number, number[]>

function loadProgress(testId: number): { answers: OptionMap; possibles?: OptionMap; endsAt: number | null } | null {
  try {
    const raw = localStorage.getItem(storageKey(testId))
    return raw ? JSON.parse(raw) : null
  } catch {
    return null
  }
}

function saveProgress(testId: number, answers: OptionMap, possibles: OptionMap, endsAt: number | null) {
  try {
    localStorage.setItem(storageKey(testId), JSON.stringify({ answers, possibles, endsAt }))
  } catch {
    // sin almacenamiento: el test sigue funcionando, solo no se puede retomar
  }
}

function clearProgress(testId: number) {
  try {
    localStorage.removeItem(storageKey(testId))
  } catch {
    // ignorar
  }
}

// ─── Estado de la vista ───────────────────────────────────────────────────────

type View =
  | { state: 'list' }
  // presetTopicIds: temas ya marcados (test de repaso que propone Oppy)
  | { state: 'config'; presetTopicIds?: number[]; presetSet?: QuestionSet }
  | { state: 'active'; detail: TestDetail; endsAt: number | null }
  | { state: 'results'; detail: TestDetail }

// ─── Configuración de un nuevo test ───────────────────────────────────────────

// Qué preguntas entran: las de los temas elegidos, solo las falladas, o falladas + las de temas que toca repasar
type QuestionSet = 'all' | 'failed' | 'review'

const QUESTION_SETS: { value: QuestionSet; label: string; description: string }[] = [
  { value: 'all', label: 'Todas', description: 'Cualquier pregunta de los temas elegidos' },
  { value: 'failed', label: 'Solo falladas', description: 'Las que fallaste o dejaste en blanco la última vez' },
  { value: 'review', label: 'Falladas + por olvidar', description: 'Además, preguntas de temas cuyo repaso toca ya' },
]

function ConfigStep({
  topics,
  examId,
  examQuestions,
  examDuration,
  distribution,
  presetTopicIds,
  presetSet,
  onStart,
  onCancel,
}: {
  // Temario efectivo de la prueba
  topics: UserTopic[]
  examId: number | null
  examQuestions: number | null
  examDuration: number | null
  // Reparto por bloques del examen real (vacío si no hay)
  distribution: TestBlockGroup[]
  presetTopicIds?: number[]
  presetSet?: QuestionSet
  onStart: (detail: TestDetail, endsAt: number | null) => void
  onCancel: () => void
}) {
  const { data: questions = [] } = useQuestions()
  // Con temas sugeridos se empieza en personalizado, solo con esos temas
  const preset = presetTopicIds?.filter((id) => topics.some((t) => Number(t.topic_id) === id)) ?? []
  const [asExam, setAsExam] = useState(distribution.length > 0 && preset.length === 0)
  const [selected, setSelected] = useState<Set<number>>(() =>
    // Por defecto, ningún tema marcado (los accesos directos de falladas/repaso parten de todo el banco)
    new Set(preset.length > 0 ? preset : presetSet ? topics.map((t) => Number(t.topic_id)) : []),
  )
  const [includeUntagged, setIncludeUntagged] = useState(preset.length === 0 && Boolean(presetSet))
  const [questionSet, setQuestionSet] = useState<QuestionSet>(presetSet ?? 'all')
  const onlyFailed = questionSet === 'failed'
  // Falladas y por olvidar solo las conoce el servidor
  const serverSet = questionSet !== 'all'
  // Por defecto, las mismas preguntas y el mismo tiempo que el examen real
  const [count, setCount] = useState(() => String(examQuestions ?? 20))
  const [timed, setTimed] = useState(examDuration !== null)
  // Tiempo proporcional al del examen real (solo si la prueba tiene preguntas y duración)
  const canProportional = (examQuestions ?? 0) > 0 && (examDuration ?? 0) > 0
  const [proportional, setProportional] = useState(canProportional)
  const [duration, setDuration] = useState(String(examDuration ?? 30))
  const { mutate, isPending, error } = useCreateTest()

  const perTopic = useMemo(() => {
    const map = new Map<number, number>()
    questions.forEach((q) => { if (q.topic_id) map.set(Number(q.topic_id), (map.get(Number(q.topic_id)) ?? 0) + 1) })
    return map
  }, [questions])

  // Temas de cada bloque, para incluir también las preguntas vinculadas solo al bloque
  // cuando el bloque entero está seleccionado
  const blockTopics = useMemo(() => {
    const map = new Map<number, number[]>()
    topics.forEach((t) => {
      if (!t.category_id) return
      const id = Number(t.category_id)
      map.set(id, [...(map.get(id) ?? []), Number(t.topic_id)])
    })
    return map
  }, [topics])

  const fullBlocks = useMemo(
    () => [...blockTopics.entries()].filter(([, ids]) => ids.every((id) => selected.has(id))).map(([id]) => id),
    [blockTopics, selected],
  )

  const everything = includeUntagged && topics.every((t) => selected.has(Number(t.topic_id)))
  const nothing = selected.size === 0 && !includeUntagged

  // Filtro de preguntas del test, tal como lo recibe el servidor
  const filter = {
    mode: (questionSet !== 'all' ? questionSet : everything ? 'full' : 'topics') as TestMode,
    exam_id: examId ?? undefined,
    // Sin filtro si entra todo el banco
    ...(everything ? {} : { topic_ids: [...selected].sort((a, b) => a - b), category_ids: fullBlocks, include_untagged: includeUntagged }),
  }
  const failedQuery = useAvailableQuestions(filter, serverSet && !asExam && !nothing)

  // Preguntas disponibles con la selección actual
  const available = useMemo(() => {
    if (serverSet) return failedQuery.data ?? null
    // Sin tema: las de esta prueba y las que no son de ninguna
    const ownUntagged = (q: (typeof questions)[number]) => !q.exam_id || examId === null || Number(q.exam_id) === examId
    // Todo: preguntas del temario de la prueba y las suyas sin tema
    if (everything) return questions.filter((q) => q.topic_id ? topics.some((t) => Number(t.topic_id) === Number(q.topic_id)) : ownUntagged(q)).length
    const blocks = new Set(fullBlocks)
    return questions.filter((q) => {
      if (q.topic_id) return selected.has(Number(q.topic_id))
      if (q.category_id) return blocks.has(Number(q.category_id))
      return includeUntagged && ownUntagged(q)
    }).length
  }, [serverSet, failedQuery.data, everything, questions, topics, selected, fullBlocks, includeUntagged, examId])

  // Reparto del examen real: preguntas disponibles en cada grupo de bloques.
  // El bloque de una pregunta es el suyo o, si no tiene, el de su tema.
  const blockNames = useMemo(() => new Map(blocksFromTopics(topics).map((b) => [b.id, b.name])), [topics])
  const examGroups = useMemo(() => {
    const topicBlock = new Map(topics.map((t) => [Number(t.topic_id), t.category_id ? Number(t.category_id) : null]))
    return distribution.map((g) => {
      const ids = new Set(g.category_ids)
      const available = questions.filter((q) => {
        const block = q.category_id ? Number(q.category_id) : q.topic_id ? topicBlock.get(Number(q.topic_id)) : null
        return block != null && ids.has(block)
      }).length
      return { ...g, available, names: g.category_ids.map((id) => blockNames.get(id) ?? 'Bloque').join(', ') }
    })
  }, [distribution, questions, topics, blockNames])
  const examTotal = distribution.reduce((sum, g) => sum + g.count, 0)
  const examAvailable = examGroups.reduce((sum, g) => sum + Math.min(g.available, g.count), 0)

  const countNum = asExam ? examTotal : parseInt(count, 10)
  // Preguntas que tendrá de verdad el test (si no hay bastantes, se usan las disponibles)
  const effectiveCount = asExam
    ? examAvailable
    : available !== null && countNum > available ? available : countNum
  // Minutos manteniendo la proporción preguntas/tiempo del examen real (p. ej. 130 preg./120 min → 60 preg./55 min)
  const proportionalMinutes = canProportional && effectiveCount > 0
    ? Math.max(1, Math.round((effectiveCount * (examDuration as number)) / (examQuestions as number)))
    : null
  const useProportional = proportional && canProportional
  const minutesValue = useProportional ? proportionalMinutes : parseInt(duration, 10)
  const validTime = !timed || (minutesValue ?? 0) > 0
  const canStart = asExam
    ? examAvailable > 0 && validTime
    : !nothing && countNum > 0 && (available === null || available > 0) && validTime

  function handleStart() {
    const minutes = timed ? minutesValue : null
    const mode: TestMode = asExam ? 'exam' : filter.mode
    mutate(
      {
        mode,
        exam_id: examId ?? undefined,
        question_count: countNum,
        duration_minutes: minutes,
        proportional_duration: minutes !== null && useProportional,
        // Sin filtro si entra todo el banco (o si se usa el reparto del examen)
        ...(asExam || everything ? {} : {
          topic_ids: [...selected],
          category_ids: fullBlocks,
          include_untagged: includeUntagged,
        }),
      },
      {
        // El servidor puede haber ajustado el tiempo si había menos preguntas de las pedidas
        onSuccess: (detail) => {
          const real = detail.test.duration_minutes
          onStart(detail, timed && real ? Date.now() + Number(real) * 60_000 : null)
        },
      },
    )
  }

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8 space-y-7">
      <div className="flex items-center gap-3">
        <button type="button" onClick={onCancel} className="text-outline hover:text-on-surface transition-colors">
          <span className="material-symbols-outlined">arrow_back</span>
        </button>
        <h2 className="text-2xl font-extrabold font-headline text-on-surface">Nuevo test</h2>
      </div>

      {distribution.length > 0 && (
        <div className="grid grid-cols-2 gap-2">
          {([
            { value: true, label: 'Como el examen real', description: `${examTotal} preguntas con el reparto por bloques` },
            { value: false, label: 'Personalizado', description: 'Eliges temas y nº de preguntas' },
          ]).map((opt) => {
            const active = asExam === opt.value
            return (
              <button
                key={opt.label}
                type="button"
                onClick={() => setAsExam(opt.value)}
                className={`text-left rounded-xl border px-3 py-3 transition-all active:scale-[0.98] ${
                  active ? 'border-primary bg-primary/5' : 'border-outline-variant/60 hover:bg-surface-container-low'
                }`}
              >
                <span className={`block text-sm font-semibold ${active ? 'text-primary' : 'text-on-surface'}`}>{opt.label}</span>
                <span className="block text-xs text-on-surface-variant leading-snug">{opt.description}</span>
              </button>
            )
          })}
        </div>
      )}

      {asExam ? (
        <div className="bg-surface-container-lowest rounded-xl divide-y divide-outline-variant/30">
          {examGroups.map((g, i) => (
            <div key={i} className="flex items-center gap-3 px-4 py-3">
              <div className="flex-1 min-w-0">
                <p className="text-sm font-semibold text-on-surface truncate">{g.names}</p>
                {g.category_ids.length > 1 && <p className="text-xs text-on-surface-variant">Al azar entre {g.category_ids.length} bloques</p>}
              </div>
              <div className="text-right shrink-0">
                <p className="text-sm font-bold text-on-surface">{g.count} preg.</p>
                {g.available < g.count && (
                  <p className="text-xs text-error">Solo tienes {g.available}</p>
                )}
              </div>
            </div>
          ))}
          {examAvailable < examTotal && (
            <p className="px-4 py-3 text-xs text-on-surface-variant">
              Te faltan preguntas en algún bloque: el test tendrá {examAvailable} en lugar de {examTotal}.
            </p>
          )}
        </div>
      ) : (
        <>
          <TopicPicker
            topics={topics}
            selected={selected}
            onChange={setSelected}
            renderMeta={(t) => {
              const n = perTopic.get(Number(t.topic_id)) ?? 0
              return <span className={`text-xs shrink-0 ${n === 0 ? 'text-outline' : 'text-on-surface-variant'}`}>{n} preg.</span>
            }}
            extra={
              <label className="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-surface-container-low select-none">
                <input type="checkbox" checked={includeUntagged} onChange={() => setIncludeUntagged(!includeUntagged)} className="w-4 h-4 accent-primary shrink-0" />
                <span className="text-sm text-on-surface-variant italic flex-1">Preguntas sin tema</span>
                <span className="text-xs text-on-surface-variant shrink-0">
                  {questions.filter((q) => !q.topic_id && !q.category_id && (!q.exam_id || examId === null || Number(q.exam_id) === examId)).length} preg.
                </span>
              </label>
            }
          />

          <div className="space-y-1.5">
            <p className="text-sm font-semibold text-on-surface">Qué preguntas entran</p>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
              {QUESTION_SETS.map((opt) => {
                const active = questionSet === opt.value
                return (
                  <button
                    key={opt.value}
                    type="button"
                    onClick={() => setQuestionSet(opt.value)}
                    className={`text-left rounded-xl border px-3 py-3 transition-all active:scale-[0.98] ${
                      active ? 'border-primary bg-primary/5' : 'border-outline-variant/60 hover:bg-surface-container-low'
                    }`}
                  >
                    <span className={`block text-sm font-semibold ${active ? 'text-primary' : 'text-on-surface'}`}>{opt.label}</span>
                    <span className="block text-xs text-on-surface-variant leading-snug">{opt.description}</span>
                  </button>
                )
              })}
            </div>
          </div>
        </>
      )}

      <div className="grid grid-cols-2 gap-4">
        <div className="space-y-1.5">
          <label className="block text-sm font-semibold text-on-surface">Nº de preguntas</label>
          <input
            type="number"
            min="1"
            value={asExam ? String(examTotal) : count}
            readOnly={asExam}
            onChange={(e) => setCount(e.target.value)}
            className={`w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary ${asExam ? 'opacity-60 cursor-not-allowed' : ''}`}
          />
          {!asExam && serverSet && available === null && !nothing && (
            <p className="text-xs text-on-surface-variant">Calculando preguntas disponibles…</p>
          )}
          {!asExam && available !== null && (
            <p className={`text-xs ${available === 0 ? 'text-error' : 'text-on-surface-variant'}`}>
              {available} {onlyFailed ? 'falladas ' : questionSet === 'review' ? 'para repasar ' : ''}disponibles con estos filtros{countNum > available && available > 0 ? ` · se usarán ${available}` : ''}
            </p>
          )}
        </div>
        <div className="space-y-1.5">
          <label className="flex items-center gap-2 text-sm font-semibold text-on-surface">
            <input type="checkbox" checked={timed} onChange={() => setTimed(!timed)} className="w-4 h-4 accent-primary" />
            Tiempo límite (min)
          </label>
          <input
            type="number"
            min="1"
            value={useProportional ? String(proportionalMinutes ?? '') : duration}
            disabled={!timed}
            readOnly={useProportional}
            onChange={(e) => setDuration(e.target.value)}
            className={`w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary disabled:opacity-40 ${timed && useProportional ? 'opacity-60 cursor-not-allowed' : ''}`}
          />
          {timed && canProportional && (
            <label className="flex items-start gap-2 pt-1 cursor-pointer select-none">
              <input
                type="checkbox"
                checked={proportional}
                onChange={() => {
                  // Al pasar a personalizado se parte del tiempo proporcional calculado
                  if (proportional && proportionalMinutes) setDuration(String(proportionalMinutes))
                  setProportional(!proportional)
                }}
                className="mt-0.5 w-4 h-4 accent-primary shrink-0"
              />
              <span className="text-xs text-on-surface-variant leading-snug">
                Proporcional al examen real ({examQuestions} preg. en {examDuration} min)
              </span>
            </label>
          )}
        </div>
      </div>

      {!asExam && nothing && <p className="text-xs text-error">Elige al menos un tema.</p>}
      {error && <p className="text-sm text-error">{error.message}</p>}

      <button
        type="button"
        onClick={handleStart}
        disabled={!canStart || isPending}
        className="signature-gradient w-full py-3 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
      >
        {isPending ? 'Preparando…' : 'Empezar test'}
        {!isPending && <span className="material-symbols-outlined text-base">play_arrow</span>}
      </button>
    </div>
  )
}

// ─── Realización del test ─────────────────────────────────────────────────────

// Lo que se ve la marca del lápiz antes de pasar de pregunta (la animación de index.css dura 600 ms)
const MARK_MS = 700

// Tic de la opción elegida. Recién marcada (drawing), un lápiz lo dibuja
function AnswerTick({ drawing }: { drawing: boolean }) {
  return (
    <svg viewBox="0 0 28 28" className="absolute inset-0 w-full h-full overflow-visible pointer-events-none" aria-hidden="true">
      <path
        d="M8 14.5 12.5 19 20.5 10"
        fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round"
        className={drawing ? 'answer-tick-draw' : undefined}
      />
      {drawing && (
        // La punta está en (0, 0): el lápiz se coloca sobre cada punto del trazo
        <g className="answer-pencil">
          <g transform="rotate(40)" stroke="#3f3a36" strokeWidth="0.8" strokeLinejoin="round">
            <path d="M0 0-3.5-8H3.5Z" fill="#f3d9b1" />
            <path d="M0 0-1.3-3H1.3Z" fill="#3f3a36" />
            <path d="M-3.5-8V-25H3.5V-8Z" fill="#f5b82e" />
            <path d="M-3.5-25V-28H3.5V-25Z" fill="#c9ced6" />
            <path d="M-3.5-28V-30.5Q-3.5-32-2-32H2Q3.5-32 3.5-30.5V-28Z" fill="#ef8f98" />
          </g>
        </g>
      )}
    </svg>
  )
}

function ActiveStep({
  detail,
  endsAt,
  onFinished,
  onExit,
}: {
  detail: TestDetail
  endsAt: number | null
  onFinished: (detail: TestDetail) => void
  onExit: () => void
}) {
  const testId = Number(detail.test.id)
  const questions = detail.questions
  const [answers, setAnswers] = useState<OptionMap>(() => loadProgress(testId)?.answers ?? {})
  // Opciones marcadas como posibles (dudas); se puede dudar sin contestar (cuenta como en blanco)
  const [possibles, setPossibles] = useState<OptionMap>(() => loadProgress(testId)?.possibles ?? {})
  const [index, setIndex] = useState(0)
  const [showGrid, setShowGrid] = useState(true)
  const [confirming, setConfirming] = useState(false)
  const [timeUp, setTimeUp] = useState(false)
  // Respuesta recién marcada: mientras dura se ve el lápiz y, si advance, al acabar se pasa a la siguiente pregunta
  const [marking, setMarking] = useState<{ optionId: number; advance: boolean } | null>(null)
  const cardRef = useRef<HTMLDivElement>(null)
  const { mutate, isPending, error } = useCompleteTest()

  // Si se había bajado para ver las opciones o la cuadrícula, que el enunciado no quede fuera de la pantalla
  const showCard = useCallback(() => {
    const card = cardRef.current
    if (card && card.getBoundingClientRect().top < 112) card.scrollIntoView({ block: 'start' })
  }, [])

  useEffect(() => {
    if (!marking) return
    const timer = setTimeout(() => {
      setMarking(null)
      if (!marking.advance) return
      setIndex((i) => i + 1)
      showCard()
    }, MARK_MS)
    return () => clearTimeout(timer)
  }, [marking, showCard])

  useEffect(() => { saveProgress(testId, answers, possibles, endsAt) }, [testId, answers, possibles, endsAt])

  const submit = useCallback(() => {
    mutate(
      {
        id: testId,
        payload: {
          answers: questions.map((q) => ({
            question_id: Number(q.question_id),
            option_ids: answers[Number(q.question_id)] ?? [],
            possible_option_ids: possibles[Number(q.question_id)] ?? [],
          })),
        },
      },
      {
        onSuccess: (result) => {
          clearProgress(testId)
          onFinished(result)
        },
      },
    )
  }, [mutate, testId, questions, answers, possibles, onFinished])

  const handleTimeUp = useCallback(() => setTimeUp(true), [])

  // Al agotarse el tiempo se corrige automáticamente, como en el examen real
  useEffect(() => {
    if (timeUp && !isPending) submit()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [timeUp])

  const q = questions[index]
  const qid = Number(q.question_id)
  const selected = answers[qid] ?? []
  const possible = possibles[qid] ?? []
  const answeredCount = questions.filter((x) => (answers[Number(x.question_id)] ?? []).length > 0).length
  const blankCount = questions.length - answeredCount
  const doubtCount = questions.filter((x) => (possibles[Number(x.question_id)] ?? []).length > 0).length

  function goTo(i: number) {
    setMarking(null)
    setIndex(i)
  }

  function askToFinish() {
    setMarking(null)
    setConfirming(true)
  }

  function choose(optionId: number) {
    let next: number[]
    let nextPossible = possible.filter((id) => id !== optionId)
    if (q.is_multiple) {
      next = selected.includes(optionId) ? selected.filter((id) => id !== optionId) : [...selected, optionId]
    } else if (selected.includes(optionId)) {
      // Pulsar la opción marcada la desmarca (para dejarla en blanco)
      next = []
    } else {
      next = [optionId]
      // Si se elige una de las posibles, la que estaba contestada pasa a ser posible
      if (possible.includes(optionId)) nextPossible = [...nextPossible, ...selected]
    }
    setAnswers((prev) => ({ ...prev, [qid]: next }))
    setPossibles((prev) => ({ ...prev, [qid]: nextPossible }))
    // Con varias correctas no se avanza: faltan opciones por marcar. Al desmarcar tampoco
    setMarking(next.includes(optionId) ? { optionId, advance: !q.is_multiple && index < questions.length - 1 } : null)
  }

  function togglePossible(optionId: number) {
    // Marcar una duda justo después de responder cancela el paso a la siguiente
    setMarking(null)
    setPossibles((prev) => {
      const current = prev[qid] ?? []
      return { ...prev, [qid]: current.includes(optionId) ? current.filter((id) => id !== optionId) : [...current, optionId] }
    })
  }

  // Atajos de teclado: 1-9 marcan la opción A, B, C… · Mayús + 1-9 la marcan como duda · las flechas cambian de pregunta.
  // Se lee e.code (no e.key) porque con Mayús la tecla 1 escribe «!» y depende de la distribución del teclado.
  // Sin lista de dependencias a propósito: el manejador usa siempre el estado del último render.
  useEffect(() => {
    function onKeyDown(e: KeyboardEvent) {
      if (confirming || timeUp || e.ctrlKey || e.metaKey || e.altKey) return
      const el = e.target as HTMLElement | null
      if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.isContentEditable)) return

      if (e.code === 'ArrowRight') {
        if (index < questions.length - 1) { e.preventDefault(); goTo(index + 1) }
        return
      }
      if (e.code === 'ArrowLeft') {
        if (index > 0) { e.preventDefault(); goTo(index - 1) }
        return
      }

      const digit = /^(?:Digit|Numpad)([1-9])$/.exec(e.code)
      const option = digit ? q.options[Number(digit[1]) - 1] : undefined
      if (!option) return
      e.preventDefault()
      // Con la tecla mantenida se irían respondiendo solas las siguientes preguntas
      if (e.repeat) return
      if (e.shiftKey) {
        // Duda: no se puede dudar de la opción que ya está marcada como respuesta
        if (!selected.includes(Number(option.id))) togglePossible(Number(option.id))
      } else {
        choose(Number(option.id))
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  })

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-6 space-y-5">
      {/* Barra superior */}
      <div className="flex items-center gap-3 bg-surface-container-lowest rounded-xl px-4 py-3">
        <button type="button" onClick={onExit} title="Salir (podrás continuar después)" className="text-outline hover:text-on-surface transition-colors">
          <span className="material-symbols-outlined">close</span>
        </button>
        <div className="flex-1 min-w-0">
          {detail.test.title && <p className="text-xs text-on-surface-variant truncate">{detail.test.title}</p>}
          <p className="text-sm font-semibold text-on-surface">Pregunta {index + 1} de {questions.length}</p>
          <p className="text-xs text-on-surface-variant">
            {answeredCount} respondidas · {blankCount} en blanco{doubtCount > 0 && ` · ${doubtCount} con dudas`}
          </p>
        </div>
        {endsAt !== null && <Countdown endsAt={endsAt} onFinish={handleTimeUp} size="sm" />}
      </div>

      <div className="h-1.5 rounded-full bg-surface-container overflow-hidden">
        <div className="h-full bg-primary transition-all" style={{ width: `${(answeredCount / questions.length) * 100}%` }} />
      </div>

      {/* Pregunta */}
      <div ref={cardRef} className="scroll-mt-28 bg-surface-container-lowest rounded-2xl p-5 sm:p-6 space-y-4">
        <p className="text-base font-semibold text-on-surface whitespace-pre-line">
          <span className="text-primary/50 font-black mr-2">{index + 1}.</span>
          {q.statement ?? '(pregunta eliminada)'}
        </p>
        {q.is_multiple && (
          <p className="text-xs font-semibold text-tertiary flex items-center gap-1">
            <span className="material-symbols-outlined text-sm">done_all</span>
            Varias respuestas correctas: marca todas
          </p>
        )}
        <div className="space-y-2">
          {q.options.map((o, i) => {
            const isSel = selected.includes(Number(o.id))
            const isPossible = possible.includes(Number(o.id))
            return (
              <div
                key={o.id}
                className={`flex items-stretch rounded-xl border transition-all ${
                  isSel
                    ? 'border-primary bg-primary/5'
                    : isPossible
                      ? 'border-dashed border-tertiary bg-tertiary/5'
                      : 'border-outline-variant/60 hover:bg-surface-container-low'
                }`}
              >
                <button
                  type="button"
                  onClick={() => choose(Number(o.id))}
                  className="flex-1 flex items-start gap-3 text-left px-4 py-3 active:scale-[0.99] transition-transform"
                >
                  <span className={`relative w-7 h-7 shrink-0 ${q.is_multiple ? 'rounded-md' : 'rounded-full'} flex items-center justify-center text-xs font-bold ${
                    isSel ? 'bg-primary text-on-primary' : isPossible ? 'bg-tertiary/15 text-tertiary' : 'bg-surface-container text-on-surface-variant'
                  }`}>
                    {isSel ? <AnswerTick drawing={marking?.optionId === Number(o.id)} /> : LETTERS[i]}
                  </span>
                  <span className="text-sm text-on-surface pt-1">{o.text}</span>
                </button>
                {/* Marcar como posible: también antes de responder, porque al responder se pasa a la siguiente */}
                {!isSel && (
                  <button
                    type="button"
                    onClick={() => togglePossible(Number(o.id))}
                    title={isPossible ? 'Quitar duda' : 'Marcar como posible (dudo con esta)'}
                    className={`shrink-0 px-3 flex items-center gap-1 text-xs font-semibold rounded-r-xl transition-colors ${
                      isPossible ? 'text-tertiary' : 'text-outline hover:text-tertiary'
                    }`}
                  >
                    <span className="material-symbols-outlined text-lg">{isPossible ? 'help' : 'question_mark'}</span>
                    {isPossible && <span className="hidden sm:inline">posible</span>}
                  </button>
                )}
              </div>
            )
          })}
        </div>
        {possible.length === 0 && (
          <p className="text-xs text-on-surface-variant flex items-center gap-1">
            <span className="material-symbols-outlined text-sm">question_mark</span>
            ¿Dudas? Marca con ? las opciones que te parecen posibles, aunque no elijas ninguna como respuesta
          </p>
        )}
      </div>

      <p className="hidden sm:block text-xs text-on-surface-variant text-center">
        Teclado: <kbd className="font-semibold">1</kbd>–<kbd className="font-semibold">{Math.min(q.options.length, 9)}</kbd> responder · <kbd className="font-semibold">Mayús</kbd> + número marcar duda · <kbd className="font-semibold">←</kbd> <kbd className="font-semibold">→</kbd> cambiar de pregunta
      </p>

      {/* Navegación */}
      <div className="flex items-center gap-2">
        <button
          type="button"
          onClick={() => goTo(index - 1)}
          disabled={index === 0}
          className="flex items-center gap-1 px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container text-on-surface hover:bg-surface-container-high disabled:opacity-40"
        >
          <span className="material-symbols-outlined text-base">chevron_left</span>
          Anterior
        </button>
        <button
          type="button"
          onClick={() => setShowGrid(!showGrid)}
          aria-expanded={showGrid}
          title={showGrid ? 'Ocultar la cuadrícula' : 'Ver todas las preguntas'}
          className="flex-1 flex items-center justify-center gap-1 px-3 py-2.5 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low"
        >
          <span className="material-symbols-outlined text-base">grid_view</span>
          <span className="hidden sm:inline">{showGrid ? 'Ocultar' : 'Ver todas'}</span>
        </button>
        {index < questions.length - 1 ? (
          <button
            type="button"
            onClick={() => goTo(index + 1)}
            className="flex items-center gap-1 px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container text-on-surface hover:bg-surface-container-high"
          >
            Siguiente
            <span className="material-symbols-outlined text-base">chevron_right</span>
          </button>
        ) : (
          <button
            type="button"
            onClick={askToFinish}
            className="flex items-center gap-1 px-4 py-2.5 rounded-xl text-sm font-bold signature-gradient text-on-primary"
          >
            Corregir
            <span className="material-symbols-outlined text-base">check</span>
          </button>
        )}
      </div>

      {showGrid && (
        <div className="grid grid-cols-8 sm:grid-cols-10 gap-1.5">
          {questions.map((x, i) => {
            const answered = (answers[Number(x.question_id)] ?? []).length > 0
            const doubted = (possibles[Number(x.question_id)] ?? []).length > 0
            return (
              <button
                key={x.question_id}
                type="button"
                onClick={() => { goTo(i); showCard() }}
                title={doubted ? 'Con dudas' : undefined}
                className={`relative aspect-square rounded-lg text-xs font-bold transition-all ${
                  i === index
                    ? 'ring-2 ring-primary'
                    : ''
                } ${answered ? 'bg-primary/15 text-primary' : 'bg-surface-container text-on-surface-variant'}`}
              >
                {i + 1}
                {doubted && <span className="absolute top-0.5 right-0.5 w-1.5 h-1.5 rounded-full bg-tertiary" />}
              </button>
            )
          })}
        </div>
      )}

      <button
        type="button"
        onClick={askToFinish}
        className="w-full py-3 rounded-xl font-bold border-2 border-primary text-primary hover:bg-primary/5 transition-all active:scale-95 flex items-center justify-center gap-2"
      >
        <span className="material-symbols-outlined text-base">fact_check</span>
        Terminar y corregir
      </button>

      {(confirming || timeUp) && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm">
          <div className="bg-surface rounded-2xl shadow-xl w-full max-w-sm p-6 space-y-4 text-center">
            {timeUp ? (
              <>
                <span className="material-symbols-outlined text-5xl text-error">timer_off</span>
                <p className="font-headline font-bold text-lg text-on-surface">¡Tiempo agotado!</p>
                <p className="text-sm text-on-surface-variant">{isPending ? 'Corrigiendo tu test…' : 'Corrigiendo con las respuestas que llevabas.'}</p>
                {error && (
                  <>
                    <p className="text-sm text-error">{error.message}</p>
                    <button type="button" onClick={submit} className="signature-gradient text-on-primary font-bold text-sm px-6 py-2.5 rounded-xl">Reintentar</button>
                  </>
                )}
              </>
            ) : (
              <>
                <p className="font-headline font-bold text-lg text-on-surface">¿Corregir el test?</p>
                <p className="text-sm text-on-surface-variant">
                  {blankCount > 0
                    ? `Te quedan ${blankCount} ${blankCount === 1 ? 'pregunta' : 'preguntas'} en blanco. Las preguntas en blanco no restan.`
                    : 'Has respondido todas las preguntas.'}
                </p>
                {error && <p className="text-sm text-error">{error.message}</p>}
                <div className="flex gap-3">
                  <button type="button" onClick={() => setConfirming(false)} className="flex-1 py-2.5 rounded-xl border border-outline-variant text-sm font-semibold text-on-surface-variant">
                    Seguir
                  </button>
                  <button type="button" onClick={submit} disabled={isPending} className="flex-1 signature-gradient text-on-primary font-bold text-sm py-2.5 rounded-xl disabled:opacity-50">
                    {isPending ? 'Corrigiendo…' : 'Corregir'}
                  </button>
                </div>
              </>
            )}
          </div>
        </div>
      )}
    </div>
  )
}

// ─── Corrección ───────────────────────────────────────────────────────────────

// Botón «Enviar a apuntes» de una pregunta fallada: añade una tarjeta a «Mis fallos» en los apuntes de su tema
function SendToNotes({ q, topicId, inNotes, onSent }: {
  q: TestQuestion
  topicId: number | null
  inNotes: boolean
  onSent: (ids: number[]) => void
}) {
  const send = useSendFailuresToNotes()
  const [error, setError] = useState<string | null>(null)

  if (inNotes) {
    return (
      <button
        type="button"
        onClick={() => topicId && navigate(`/notes?topic=${topicId}`)}
        className="flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline"
      >
        <span className="material-symbols-outlined text-base" style={{ fontVariationSettings: "'FILL' 1" }}>check_circle</span>
        En tus apuntes · abrir
      </button>
    )
  }

  if (!topicId) return null

  function handleSend() {
    setError(null)
    send.mutate(
      { question_ids: [Number(q.question_id)], test_id: Number(q.test_attempt_id) },
      {
        onSuccess: (res) => {
          if (res.added.length + res.skipped.filter((s) => s.reason === 'already').length > 0) onSent([Number(q.question_id)])
          else setError('No se pudo enviar: la pregunta no tiene un tema válido.')
        },
        onError: () => setError('No se pudo enviar a tus apuntes. Inténtalo de nuevo.'),
      },
    )
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      <button
        type="button"
        onClick={handleSend}
        disabled={send.isPending}
        className="flex items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/5 px-2.5 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 active:scale-[0.97] disabled:opacity-50"
      >
        <span className="material-symbols-outlined text-base">edit_note</span>
        {send.isPending ? 'Enviando…' : 'Enviar a apuntes'}
      </button>
      {error && <span className="text-xs text-error">{error}</span>}
    </div>
  )
}

function QuestionReview({ q, n, topics, inNotes, onSent }: {
  q: TestQuestion
  n: number
  topics: UserTopic[]
  inNotes: boolean
  onSent: (ids: number[]) => void
}) {
  const update = useUpdateQuestion()
  const [linked, setLinked] = useState<UserTopic | null>(null)
  const selected = new Set(q.selected_option_ids.map(Number))
  const possible = new Set((q.possible_option_ids ?? []).map(Number))
  const resultStyle = {
    correct: { label: 'Acierto', cls: 'bg-primary/10 text-primary', icon: 'check_circle' },
    wrong:   { label: 'Fallo',   cls: 'bg-error/10 text-error', icon: 'cancel' },
    blank:   { label: 'En blanco', cls: 'bg-surface-container-high text-on-surface-variant', icon: 'radio_button_unchecked' },
  }[q.result ?? 'blank']

  function assignTopic(topicId: number) {
    const topic = topics.find((t) => Number(t.topic_id) === topicId) ?? null
    update.mutate(
      { id: Number(q.question_id), payload: { topic_id: topicId } },
      { onSuccess: () => setLinked(topic) },
    )
  }

  const untagged = !q.topic_id && !q.category_id && !linked
  // Tema al que iría la tarjeta: el de la pregunta o el que se acaba de asignar aquí
  const noteTopicId = linked ? Number(linked.topic_id) : q.topic_id ? Number(q.topic_id) : null
  const canSend = q.statement !== null && q.result !== 'correct'

  return (
    <div className="bg-surface-container-lowest rounded-xl px-4 py-4 space-y-3">
      <div className="flex items-start gap-3">
        <span className="text-primary/50 font-black text-sm shrink-0 pt-0.5">{n}.</span>
        <p className="flex-1 text-sm font-semibold text-on-surface whitespace-pre-line">{q.statement ?? '(pregunta eliminada)'}</p>
        <span className={`shrink-0 flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-full ${resultStyle.cls}`}>
          <span className="material-symbols-outlined text-sm">{resultStyle.icon}</span>
          {resultStyle.label}
        </span>
      </div>

      <ul className="space-y-1.5">
        {q.options.map((o, i) => {
          const isCorrect = Number(o.is_correct) === 1
          const isSel = selected.has(Number(o.id))
          const isPossible = possible.has(Number(o.id))
          const cls = isCorrect
            ? 'border-primary/40 bg-primary/5 text-on-surface'
            : isSel
              ? 'border-error/40 bg-error/5 text-on-surface'
              : isPossible
                ? 'border-dashed border-tertiary/50 text-on-surface-variant'
                : 'border-transparent text-on-surface-variant'
          return (
            <li key={o.id} className={`flex items-start gap-2 rounded-lg border px-3 py-2 text-sm ${cls}`}>
              <span className="font-bold shrink-0">{LETTERS[i]})</span>
              <span className="flex-1">{o.text}</span>
              {isSel && (
                <span className={`material-symbols-outlined text-base shrink-0 ${isCorrect ? 'text-primary' : 'text-error'}`}>
                  {isCorrect ? 'check' : 'close'}
                </span>
              )}
              {isPossible && <span className="text-xs font-semibold text-tertiary shrink-0">dudabas</span>}
              {!isSel && isCorrect && <span className="text-xs font-semibold text-primary shrink-0">correcta</span>}
            </li>
          )
        })}
      </ul>

      {q.explanation && (
        <p className="text-xs text-on-surface-variant bg-surface-container-low rounded-lg px-3 py-2 whitespace-pre-line">
          <strong className="text-on-surface">Explicación:</strong> {q.explanation}
        </p>
      )}

      {canSend && <SendToNotes q={q} topicId={noteTopicId} inNotes={inNotes} onSent={onSent} />}

      {untagged ? (
        q.statement !== null && topics.length > 0 && (
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="text-on-surface-variant">¿De qué tema es?</span>
            <select
              defaultValue=""
              disabled={update.isPending}
              onChange={(e) => e.target.value && assignTopic(Number(e.target.value))}
              className="flex-1 min-w-[10rem] bg-surface border border-outline-variant rounded-lg px-2 py-1.5 text-xs text-on-surface focus:outline-none focus:border-primary"
            >
              <option value="">Elegir tema…</option>
              {topics.map((t) => <option key={t.topic_id} value={Number(t.topic_id)}>{t.topic_number}. {t.title}</option>)}
            </select>
          </div>
        )
      ) : (
        <div className="flex items-center gap-2">
          <QuestionLinkChip
            question={linked
              ? { topic_id: Number(linked.topic_id), topic_number: linked.topic_number, topic_title: linked.title, category_name: null }
              : { topic_id: q.topic_id, topic_number: q.topic_number, topic_title: q.topic_title, category_name: null }}
          />
          {linked && <span className="text-xs text-on-surface-variant">Contará para tus repasos en los próximos tests</span>}
        </div>
      )}
    </div>
  )
}

function ResultsStep({ detail, topics, onBack }: { detail: TestDetail; topics: UserTopic[]; onBack: () => void }) {
  const setSlot = useTestResultStore((s) => s.setSlot)
  // Filtros de la corrección: sin ninguno se ven todas; con los dos, fallos y blancos + acertadas con dudas
  const [showFailed, setShowFailed] = useState(false)
  const [showDoubtedCorrect, setShowDoubtedCorrect] = useState(false)
  // Preguntas que ya están en los apuntes (las que venían marcadas + las enviadas desde esta pantalla)
  const [inNotes, setInNotes] = useState<Set<number>>(() => new Set(detail.questions.filter((q) => q.in_notes).map((q) => Number(q.question_id))))
  const sendAll = useSendFailuresToNotes()
  const [bulkMessage, setBulkMessage] = useState<string | null>(null)
  const t = detail.test
  const topicName = useMemo(() => new Map(topics.map((x) => [Number(x.topic_id), `T${x.topic_number} · ${x.title}`])), [topics])
  const untaggedCount = detail.questions.filter((q) => !q.topic_id && q.statement !== null).length
  const summary = detail.topic_summary ?? null
  const applied = summary?.filter((s) => s.applied) ?? []
  const notApplied = summary?.filter((s) => !s.applied) ?? []
  const doubted = detail.questions.filter((q) => (q.possible_option_ids ?? []).length > 0)
  const doubtedCorrect = doubted.filter((q) => q.result === 'correct').length

  const shown = detail.questions
    .map((q, i) => ({ q, n: i + 1 }))
    .filter(({ q }) => {
      if (!showFailed && !showDoubtedCorrect) return true
      if (q.result !== 'correct') return showFailed
      return showDoubtedCorrect && (q.possible_option_ids ?? []).length > 0
    })

  // Fallos y blancos con tema que aún no están en los apuntes
  const sendable = detail.questions.filter((q) => q.statement !== null && q.result !== 'correct' && !!q.topic_id && !inNotes.has(Number(q.question_id)))

  function markSent(ids: number[]) {
    setInNotes((cur) => new Set([...cur, ...ids]))
  }

  function handleSendAll() {
    setBulkMessage(null)
    sendAll.mutate(
      { question_ids: sendable.map((q) => Number(q.question_id)), test_id: Number(t.id) },
      {
        onSuccess: (res) => {
          markSent([...res.added, ...res.skipped.filter((x) => x.reason === 'already')].map((x) => x.question_id))
          const topicCount = new Set(res.added.map((x) => x.topic_id)).size
          setBulkMessage(res.added.length > 0
            ? `${res.added.length} ${res.added.length === 1 ? 'pregunta enviada' : 'preguntas enviadas'} a «Mis fallos» de ${topicCount} ${topicCount === 1 ? 'tema' : 'temas'}.`
            : 'No había nada nuevo que enviar.')
        },
        onError: () => setBulkMessage('No se pudieron enviar. Inténtalo de nuevo.'),
      },
    )
  }

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8 space-y-6">
      <div className="flex items-center gap-3">
        <button type="button" onClick={onBack} className="text-outline hover:text-on-surface transition-colors">
          <span className="material-symbols-outlined">arrow_back</span>
        </button>
        <h2 className="text-2xl font-extrabold font-headline text-on-surface">Resultado</h2>
        <span className="text-xs text-on-surface-variant ml-auto">{t.completed_at ? formatDate(t.completed_at) : ''}</span>
      </div>

      {/* Nota */}
      <div className="bg-surface-container-lowest rounded-2xl p-6 text-center space-y-3">
        {t.title && <p className="text-sm font-semibold text-on-surface break-words">{t.title}</p>}
        <p className={`text-6xl font-black font-headline tracking-tighter ${scoreColor(t.score)}`}>
          {formatScore(t.score)}<span className="text-2xl text-on-surface-variant font-bold"> / 10</span>
        </p>
        <div className="flex justify-center gap-2 flex-wrap text-xs font-bold">
          <span className="px-2.5 py-1 rounded-full bg-primary/10 text-primary">{t.correct_count} aciertos</span>
          <span className="px-2.5 py-1 rounded-full bg-error/10 text-error">{t.wrong_count} fallos</span>
          <span className="px-2.5 py-1 rounded-full bg-surface-container-high text-on-surface-variant">{t.blank_count} en blanco</span>
        </div>
        {doubted.length > 0 && (
          <p className="text-xs text-tertiary font-semibold">
            Con dudas: {doubtedCorrect} de {doubted.length} acertadas ({Math.round((doubtedCorrect / doubted.length) * 100)}%)
          </p>
        )}
        <p className="text-xs text-on-surface-variant">{t.question_count} preguntas · {penaltyLabel(t.penalty)}</p>
      </div>

      {/* Con una sesión libre en marcha: pasar a otro tema o terminar */}
      <div ref={setSlot} className="empty:hidden" />

      {/* Oppy: en qué has fallado y qué repasar */}
      <OppyTestCard testId={Number(t.id)} />

      {/* Efecto en el plan de repasos (solo justo tras corregir) */}
      {summary && (
        <div className="bg-surface-container-lowest rounded-2xl p-5 space-y-3">
          <p className="text-sm font-semibold text-on-surface flex items-center gap-2">
            <span className="material-symbols-outlined text-primary text-lg">event_repeat</span>
            Tu plan de repasos
          </p>
          {applied.length > 0 ? (
            <ul className="space-y-1.5">
              {applied.map((s) => (
                <li key={s.topic_id} className="flex items-center gap-2 text-sm">
                  <span className="flex-1 truncate text-on-surface">{topicName.get(s.topic_id) ?? `Tema ${s.topic_id}`}</span>
                  <span className="text-xs text-on-surface-variant shrink-0">{s.correct}/{s.total}</span>
                  <span className={`text-xs font-bold shrink-0 ${(s.review_score ?? 0) >= PASS_SCORE ? 'text-primary' : 'text-error'}`}>
                    {(s.review_score ?? 0) >= PASS_SCORE ? 'repaso aplazado' : 'repaso adelantado'}
                  </span>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-on-surface-variant">Este test no ha cambiado tu plan de repasos.</p>
          )}
          {notApplied.length > 0 && (
            <p className="text-xs text-on-surface-variant">
              {notApplied.length} {notApplied.length === 1 ? 'tema tenía' : 'temas tenían'} menos de 3 preguntas en el test y no se han ajustado.
            </p>
          )}
          {untaggedCount > 0 && (
            <p className="text-xs text-on-surface-variant">
              {untaggedCount} {untaggedCount === 1 ? 'pregunta sin tema solo ha contado' : 'preguntas sin tema solo han contado'} para la nota. Puedes asignarles un tema abajo.
            </p>
          )}
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <p className="text-sm font-semibold text-on-surface">Corrección</p>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
          <label className="flex items-center gap-2 text-sm text-on-surface-variant cursor-pointer select-none">
            <input type="checkbox" checked={showFailed} onChange={() => setShowFailed(!showFailed)} className="w-4 h-4 accent-primary" />
            Solo fallos y blancos
          </label>
          {doubtedCorrect > 0 && (
            <label className="flex items-center gap-2 text-sm text-on-surface-variant cursor-pointer select-none">
              <input type="checkbox" checked={showDoubtedCorrect} onChange={() => setShowDoubtedCorrect(!showDoubtedCorrect)} className="w-4 h-4 accent-primary" />
              Solo acertadas con dudas ({doubtedCorrect})
            </label>
          )}
        </div>
      </div>

      {(sendable.length > 0 || bulkMessage) && (
        <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-primary/20 bg-primary/5 px-4 py-3">
          <span className="material-symbols-outlined text-primary">edit_note</span>
          <p className="min-w-0 flex-1 text-sm text-on-surface">
            {bulkMessage ?? `Guarda tus ${sendable.length === 1 ? 'fallo' : `${sendable.length} fallos`} en los apuntes de cada tema para repasarlos con calma.`}
          </p>
          {sendable.length > 0 && (
            <button
              type="button"
              onClick={handleSendAll}
              disabled={sendAll.isPending}
              className="rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary transition-opacity hover:opacity-90 disabled:opacity-50"
            >
              {sendAll.isPending ? 'Enviando…' : `Enviar ${sendable.length === 1 ? 'el fallo' : `los ${sendable.length} fallos`} a apuntes`}
            </button>
          )}
        </div>
      )}

      <div className="space-y-3">
        {shown.map(({ q, n }) => (
          <QuestionReview key={q.question_id} q={q} n={n} topics={topics} inNotes={inNotes.has(Number(q.question_id))} onSent={markSent} />
        ))}
        {shown.length === 0 && <p className="text-sm text-on-surface-variant text-center py-6">¡Sin fallos!</p>}
      </div>
    </div>
  )
}

// ─── Historial y estadísticas ─────────────────────────────────────────────────

function StatsPanel({ stats }: { stats: TestStats }) {
  const summary = stats.summary
  if (!summary || summary.completed === 0) return null

  const avg = summary.avg_last5 ?? 0
  const weakest = stats.by_topic
    .filter((s) => s.total >= 3)
    .sort((a, b) => pct(a) - pct(b))
    .slice(0, 5)
  const byDoubt = stats.by_doubt ?? []
  const hasDoubts = byDoubt.some((d) => d.candidates > 1)

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-3 gap-2">
        {[
          { label: 'Última nota', value: formatScore(summary.last_score), cls: scoreColor(summary.last_score) },
          { label: 'Media últimos 5', value: formatScore(avg), cls: scoreColor(avg) },
          { label: 'Tests hechos', value: String(summary.completed), cls: 'text-on-surface' },
        ].map((s) => (
          <div key={s.label} className="bg-surface-container-lowest rounded-xl px-3 py-3 text-center">
            <p className={`text-2xl font-black font-headline ${s.cls}`}>{s.value}</p>
            <p className="text-xs text-on-surface-variant">{s.label}</p>
          </div>
        ))}
      </div>

      {hasDoubts && (
        <div className="bg-surface-container-lowest rounded-xl px-4 py-4 space-y-2">
          <p className="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Aciertos según tus dudas</p>
          {byDoubt.map((d) => {
            const inPct = d.total > 0 ? Math.round((d.in_candidates / d.total) * 100) : 0
            return (
              <div key={d.candidates} className="space-y-1">
                <div className="flex justify-between text-xs">
                  <span className="text-on-surface">{d.candidates === 1 ? 'Sin dudas' : `Dudando entre ${d.candidates}`}</span>
                  <span className="text-on-surface-variant shrink-0 ml-2">{pct(d)}% · {d.total} resp.</span>
                </div>
                <div className="h-1.5 rounded-full bg-surface-container overflow-hidden">
                  <div className={`h-full ${d.candidates === 1 ? 'bg-primary' : 'bg-tertiary'}`} style={{ width: `${pct(d)}%` }} />
                </div>
                {d.candidates > 1 && (
                  <p className="text-xs text-on-surface-variant">La correcta estaba entre tus opciones el {inPct}% de las veces</p>
                )}
              </div>
            )
          })}
        </div>
      )}

      {(stats.by_category.length > 0 || weakest.length > 0) && (
        <div className="bg-surface-container-lowest rounded-xl px-4 py-4 space-y-4">
          {stats.by_category.length > 0 && (
            <div className="space-y-2">
              <p className="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Aciertos por bloque</p>
              {stats.by_category.map((c) => (
                <div key={c.category_id} className="space-y-1">
                  <div className="flex justify-between text-xs">
                    <span className="text-on-surface truncate">{c.category_name ?? 'Bloque'}</span>
                    <span className="text-on-surface-variant shrink-0 ml-2">{pct(c)}% · {c.total} resp.</span>
                  </div>
                  <div className="h-1.5 rounded-full bg-surface-container overflow-hidden">
                    <div className="h-full bg-primary" style={{ width: `${pct(c)}%` }} />
                  </div>
                </div>
              ))}
            </div>
          )}
          {weakest.length > 0 && (
            <div className="space-y-1.5">
              <p className="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Temas más flojos</p>
              {weakest.map((s) => (
                <div key={s.topic_id} className="flex items-center gap-2 text-sm">
                  <span className="text-xs font-black text-primary/50 w-6 shrink-0">{s.topic_number}</span>
                  <span className="flex-1 truncate text-on-surface">{s.topic_title}</span>
                  <span className="text-xs font-bold text-error shrink-0">{pct(s)}%</span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  )
}

function TestCard({ test, onOpen, onDiscard }: { test: TestAttempt; onOpen: () => void; onDiscard: () => void }) {
  const done = test.status === 'completed'
  return (
    <div className="bg-surface-container-lowest rounded-xl px-5 py-4 flex items-center gap-4 transition-all hover:shadow-md">
      <button type="button" onClick={onOpen} className="flex-1 min-w-0 flex items-center gap-4 text-left">
        <div className={`w-14 text-center shrink-0 ${done ? scoreColor(test.score) : 'text-on-surface-variant'}`}>
          {done
            ? <p className="text-2xl font-black font-headline">{formatScore(test.score)}</p>
            : <span className="material-symbols-outlined text-3xl">pending</span>}
        </div>
        <div className="min-w-0">
          <p className="text-sm font-semibold text-on-surface break-words">
            {test.title ?? MODE_LABEL[test.mode]} · {test.question_count} preguntas
          </p>
          <p className="text-xs text-on-surface-variant">
            {formatDate(test.created_at)}
            {done && ` · ${test.correct_count} ✓ ${test.wrong_count} ✗ ${test.blank_count} –`}
            {!done && ' · En curso, pulsa para continuar'}
          </p>
        </div>
      </button>
      <button type="button" onClick={onDiscard} title="Eliminar" className="text-outline hover:text-error transition-colors shrink-0">
        <span className="material-symbols-outlined text-lg">delete</span>
      </button>
    </div>
  )
}

// ─── Página principal ─────────────────────────────────────────────────────────

// Lee ?open=ID (test preparado por el asistente de IA) y lo quita de la URL
function takeOpenParam(): number | null {
  const params = new URLSearchParams(window.location.search)
  const id = Number(params.get('open'))
  if (!params.has('open')) return null
  params.delete('open')
  const rest = params.toString()
  window.history.replaceState({}, '', `${window.location.pathname}${rest ? `?${rest}` : ''}`)
  return Number.isInteger(id) && id > 0 ? id : null
}

// Vista para un test ya cargado: el resultado si está corregido o la realización si está en curso
function viewForDetail(detail: TestDetail): View {
  if (detail.test.status === 'completed') return { state: 'results', detail }
  const saved = loadProgress(Number(detail.test.id))
  const minutes = toNumber(detail.test.duration_minutes)
  // Si no hay progreso guardado en este navegador, el temporizador vuelve a empezar
  const endsAt = saved?.endsAt ?? (minutes ? Date.now() + minutes * 60_000 : null)
  return { state: 'active', detail, endsAt }
}

// Lee ?practice=1,2 y lo quita de la URL para que no se repita al volver
function practiceView(): View | null {
  const params = new URLSearchParams(window.location.search)
  const raw = params.get('practice')
  if (!raw) return null
  const ids = raw.split(',').map(Number).filter((n) => Number.isInteger(n) && n > 0)
  params.delete('practice')
  const rest = params.toString()
  window.history.replaceState({}, '', `${window.location.pathname}${rest ? `?${rest}` : ''}`)
  return ids.length > 0 ? { state: 'config', presetTopicIds: ids } : null
}

export function Tests() {
  const { data: examsData, isLoading: examsLoading } = useExams()
  const { data: topicsData } = useTopics()
  const { data: questions = [], isLoading: questionsLoading } = useQuestions()
  const { data: testsPages, isLoading: testsLoading, hasNextPage, fetchNextPage, isFetchingNextPage } = useTests()
  const deleteTest = useDeleteTest()
  const [tab, setTab] = useState<'tests' | 'questions'>(() =>
    new URLSearchParams(window.location.search).get('tab') === 'preguntas' ? 'questions' : 'tests',
  )
  const [view, setView] = useState<View>(() => practiceView() ?? { state: 'list' })
  const [opening, setOpening] = useState(false)
  const [examId, setExamId] = useState<number | null>(null)

  // Pruebas con ejercicio tipo test; los tests usan la configuración y el temario de la elegida
  const testExams = useMemo(() => (examsData?.exams ?? []).filter((e) => hasTest(e.type)), [examsData])
  const exam = testExams.find((e) => e.id === examId) ?? testExams[0] ?? null
  const allTopics = useMemo(() => topicsData?.topics ?? [], [topicsData])
  const topics = useMemo(
    () => exam ? allTopics.filter((t) => exam.effective_topic_ids.includes(Number(t.topic_id))) : allTopics,
    [allTopics, exam],
  )
  const examQuestions = toNumber(exam?.test_question_count)
  const examDuration = toNumber(exam?.test_duration_minutes)
  const examOptions = toNumber(exam?.test_options_count) ?? 4
  const tests = useMemo(() => testsPages?.pages.flatMap((p) => p.tests) ?? [], [testsPages])
  const testsStats = testsPages?.pages[0]?.stats ?? null
  const testsTotal = testsPages?.pages[0]?.total ?? 0

  // Desde Oppy: "Test de repaso" (/tests?practice=1,2,3) o abrir un test preparado (/tests?open=ID),
  // también si ya estamos en /tests
  const [openError, setOpenError] = useState<string | null>(null)
  useEffect(() => {
    const openFromUrl = () => {
      const id = takeOpenParam()
      if (id === null) return
      fetchTest(id)
        .then((detail) => { setOpenError(null); setView(viewForDetail(detail)) })
        .catch(() => setOpenError('No se ha encontrado ese test. Puede que se haya borrado.'))
    }
    const handler = () => {
      const v = practiceView()
      if (v) setView(v)
      openFromUrl()
    }
    openFromUrl()
    window.addEventListener('popstate', handler)
    return () => window.removeEventListener('popstate', handler)
  }, [])

  const finish = useCallback((detail: TestDetail) => {
    // En una sesión libre también vale un test del tema hecho por libre, no solo el que propone el temporizador
    const { activeSession, updateFree } = useAppStore.getState()
    const topicId = activeSession?.free?.topicId ?? null
    if (topicId !== null && detail.questions.length > 0 && detail.questions.every((q) => Number(q.topic_id) === topicId)) {
      updateFree({ testId: Number(detail.test.id), final: false })
    }
    setView({ state: 'results', detail })
    // Se corrige desde el final del test: el resultado está arriba
    window.scrollTo(0, 0)
  }, [])

  async function openTest(test: TestAttempt) {
    setOpening(true)
    try {
      setView(viewForDetail(await fetchTest(Number(test.id))))
    } finally {
      setOpening(false)
    }
  }

  async function discard(test: TestAttempt) {
    const msg = test.status === 'completed'
      ? '¿Eliminar este test del historial? Los ajustes que hizo en tu plan de repasos se mantienen.'
      : '¿Descartar este test en curso?'
    if (!window.confirm(msg)) return
    await deleteTest.mutateAsync(Number(test.id))
    clearProgress(Number(test.id))
  }

  if (view.state === 'config') {
    return (
      <ConfigStep
        topics={topics}
        examId={exam?.id ?? null}
        examQuestions={examQuestions}
        examDuration={examDuration}
        distribution={parseDistribution(exam?.test_block_distribution)}
        presetTopicIds={view.presetTopicIds}
        presetSet={view.presetSet}
        onStart={(detail, endsAt) => setView({ state: 'active', detail, endsAt })}
        onCancel={() => setView({ state: 'list' })}
      />
    )
  }

  if (view.state === 'active') {
    return (
      <ActiveStep
        detail={view.detail}
        endsAt={view.endsAt}
        onFinished={finish}
        onExit={() => setView({ state: 'list' })}
      />
    )
  }

  if (view.state === 'results') {
    return <ResultsStep detail={view.detail} topics={allTopics} onBack={() => setView({ state: 'list' })} />
  }

  const isLoading = examsLoading || testsLoading || questionsLoading

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8">
      <div className="flex items-start justify-between gap-4 mb-6">
        <div>
          <h1 className="text-3xl font-extrabold font-headline text-on-surface tracking-tight">Tests</h1>
          {exam ? (
            <p className="text-sm text-on-surface-variant mt-1">
              {[
                examQuestions && `${examQuestions} preguntas`,
                examDuration && `${examDuration} min`,
                penaltyLabel(exam.test_penalty),
              ].filter(Boolean).join(' · ')}
            </p>
          ) : (
            <button type="button" onClick={() => navigate('/oposicion')} className="text-sm text-primary hover:underline underline-offset-4 mt-1 text-left">
              Añade una prueba tipo test en Mi proceso
            </button>
          )}
        </div>
        {tab === 'tests' && (
          <button
            type="button"
            onClick={() => setView({ state: 'config' })}
            disabled={questions.length === 0}
            title={questions.length === 0 ? 'Añade preguntas a tu banco primero' : undefined}
            className="signature-gradient text-on-primary font-bold px-4 py-2.5 rounded-xl transition-all hover:scale-105 active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center gap-2 text-sm shrink-0"
          >
            <span className="material-symbols-outlined text-base">add</span>
            Nuevo test
          </button>
        )}
      </div>

      {tab === 'tests' && (
        <ExamSelector exams={testExams} value={exam?.id ?? null} onChange={setExamId} className="mb-4" />
      )}

      {tab === 'tests' && questions.length > 0 && (
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-4">
          {([
            { set: 'failed' as const, icon: 'error', label: 'Test de falladas', description: 'Solo las preguntas que fallaste' },
            { set: 'review' as const, icon: 'psychology', label: 'Repaso inteligente', description: 'Falladas + temas a punto de olvidarse' },
          ]).map((q) => (
            <button
              key={q.set}
              type="button"
              onClick={() => setView({ state: 'config', presetSet: q.set })}
              className="flex items-center gap-3 text-left rounded-xl border border-outline-variant/60 px-4 py-3 hover:bg-surface-container-low transition-all active:scale-[0.98]"
            >
              <span className="material-symbols-outlined text-primary">{q.icon}</span>
              <span>
                <span className="block text-sm font-semibold text-on-surface">{q.label}</span>
                <span className="block text-xs text-on-surface-variant">{q.description}</span>
              </span>
            </button>
          ))}
        </div>
      )}

      {openError && (
        <p className="mb-4 text-sm text-error">{openError}</p>
      )}

      <div className="flex rounded-xl overflow-hidden border border-outline-variant/50 mb-6">
        {([
          { key: 'tests' as const, label: 'Simulacros', icon: 'quiz' },
          { key: 'questions' as const, label: `Preguntas (${questions.length})`, icon: 'help_center' },
        ]).map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => setTab(t.key)}
            className={`flex-1 flex items-center justify-center gap-1.5 py-2.5 text-sm font-semibold transition-all ${
              tab === t.key ? 'bg-primary/10 text-primary border-b-2 border-primary' : 'text-on-surface-variant hover:bg-surface-container-low'
            }`}
          >
            <span className="material-symbols-outlined text-base">{t.icon}</span>
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'questions' ? (
        <QuestionBank defaultOptions={examOptions} examId={exam?.id ?? null} />
      ) : isLoading ? (
        <div className="space-y-2 animate-pulse">
          {Array.from({ length: 4 }).map((_, i) => <div key={i} className="h-20 bg-surface-container rounded-xl" />)}
        </div>
      ) : questions.length === 0 && tests.length === 0 ? (
        <div className="flex flex-col items-center py-16 text-center">
          <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">quiz</span>
          <p className="text-lg font-bold text-on-surface">Empieza creando tu banco de preguntas</p>
          <p className="text-sm text-on-surface-variant mt-1 max-w-sm">
            Con tus preguntas podrás hacer simulacros del examen tipo test. Las que vincules a un tema ajustarán tu plan de repasos.
          </p>
          <button
            type="button"
            onClick={() => setTab('questions')}
            className="mt-5 signature-gradient text-on-primary font-bold text-sm px-5 py-2.5 rounded-xl"
          >
            Añadir preguntas
          </button>
        </div>
      ) : (
        <div className={`space-y-6 ${opening ? 'opacity-60 pointer-events-none' : ''}`}>
          {testsStats && <StatsPanel stats={testsStats} />}
          {tests.length === 0 ? (
            <p className="text-sm text-on-surface-variant text-center py-10">Aún no has hecho ningún test.</p>
          ) : (
            <div className="space-y-2">
              {tests.map((t) => (
                <TestCard key={t.id} test={t} onOpen={() => openTest(t)} onDiscard={() => discard(t)} />
              ))}
              {hasNextPage && (
                <button
                  type="button"
                  onClick={() => void fetchNextPage()}
                  disabled={isFetchingNextPage}
                  className="w-full py-2.5 rounded-xl text-sm font-semibold bg-surface-container text-on-surface hover:bg-surface-container-high disabled:opacity-50"
                >
                  {isFetchingNextPage ? 'Cargando…' : `Ver más (${tests.length} de ${testsTotal})`}
                </button>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
