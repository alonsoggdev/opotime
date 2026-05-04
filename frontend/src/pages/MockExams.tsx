import { useState, useEffect, useRef } from 'react'
import { useTopics } from '../hooks/useTopics'
import { useExams } from '../hooks/useExams'
import { useMockExams, useCreateMockExam, useCompleteMockExam } from '../hooks/useMockExams'
import type { MockExam, UserTopic } from '../types'

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDuration(minutes: number): string {
  if (minutes < 60) return `${minutes} min`
  const h = Math.floor(minutes / 60)
  const m = minutes % 60
  return m > 0 ? `${h}h ${m}min` : `${h}h`
}

function formatDate(dateStr: string): string {
  return new Intl.DateTimeFormat('es-ES', {
    day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
  }).format(new Date(dateStr))
}

// ─── Probabilidad de éxito (distribución hipergeométrica) ────────────────────

function logChoose(n: number, k: number): number {
  if (k < 0 || k > n) return -Infinity
  if (k === 0 || k === n) return 0
  const top = Math.min(k, n - k)
  let r = 0
  for (let i = 0; i < top; i++) r += Math.log(n - i) - Math.log(i + 1)
  return r
}

export function calcSuccessProb(total: number, mastered: number, drawn: number, toDevelop: number): number {
  if (total <= 0 || drawn <= 0 || toDevelop <= 0 || drawn > total) return 0
  if (mastered <= 0) return 0
  if (mastered >= total) return 1
  // P(X >= D) = 1 - P(X < D)
  const logDenom = logChoose(total, drawn)
  let probFailure = 0
  for (let x = 0; x < toDevelop; x++) {
    const logNum = logChoose(mastered, x) + logChoose(total - mastered, drawn - x)
    if (isFinite(logNum)) probFailure += Math.exp(logNum - logDenom)
  }
  return Math.max(0, Math.min(1, 1 - probFailure))
}

// ─── Timer ────────────────────────────────────────────────────────────────────

function Countdown({ endsAt, onFinish }: { endsAt: number; onFinish: () => void }) {
  const [remaining, setRemaining] = useState(() => Math.max(0, endsAt - Date.now()))
  const fired = useRef(false)

  useEffect(() => {
    const id = setInterval(() => {
      const left = Math.max(0, endsAt - Date.now())
      setRemaining(left)
      if (left === 0 && !fired.current) {
        fired.current = true
        clearInterval(id)
        onFinish()
      }
    }, 500)
    return () => clearInterval(id)
  }, [endsAt, onFinish])

  const totalSecs = Math.ceil(remaining / 1000)
  const h = Math.floor(totalSecs / 3600)
  const m = Math.floor((totalSecs % 3600) / 60)
  const s = totalSecs % 60
  const pad = (n: number) => String(n).padStart(2, '0')
  const urgent = remaining < 5 * 60 * 1000

  return (
    <div className={`text-6xl font-black font-headline tracking-tighter tabular-nums ${urgent ? 'text-error' : 'text-on-surface'}`}>
      {h > 0 && <>{pad(h)}:</>}{pad(m)}:{pad(s)}
    </div>
  )
}

// ─── Estado de la máquina de estados ─────────────────────────────────────────

type View =
  | { state: 'list' }
  | { state: 'config' }
  | { state: 'drawing'; mock: MockExam; endsAt: number }
  | { state: 'active';  mock: MockExam; endsAt: number }
  | { state: 'results'; mock: MockExam }

// ─── Pantalla de sorteo (animación 3 s) ──────────────────────────────────────

function DrawingScreen({ mock, onDone }: { mock: MockExam; endsAt: number; onDone: () => void }) {
  const [visibleCount, setVisibleCount] = useState(0)
  const [phase, setPhase] = useState<'shuffling' | 'revealing' | 'ready'>('shuffling')

  useEffect(() => {
    // 0.8 s shuffling → empezar a revelar
    const t1 = setTimeout(() => setPhase('revealing'), 800)

    // Revelar un tema cada 350 ms a partir de 0.8 s
    const perTopic = 350
    const revealTimers = mock.drawn_topics.map((_, i) =>
      setTimeout(() => setVisibleCount(i + 1), 800 + i * perTopic)
    )

    // Después de que todos estén visibles + 600 ms → ready
    const totalReveal = 800 + mock.drawn_topics.length * perTopic + 600
    const t2 = setTimeout(() => setPhase('ready'), totalReveal)

    // A los 3 s en total → pasar al timer
    const t3 = setTimeout(() => onDone(), 3000)

    return () => {
      clearTimeout(t1)
      clearTimeout(t2)
      clearTimeout(t3)
      revealTimers.forEach(clearTimeout)
    }
  }, [mock.drawn_topics, onDone])

  return (
    <div className="fixed inset-0 z-50 bg-surface flex flex-col items-center justify-center px-6">
      {/* Icono giratorio + título */}
      <div className="flex flex-col items-center mb-10">
        <span
          className={`material-symbols-outlined text-7xl text-primary mb-4 transition-all duration-500 ${
            phase === 'shuffling' ? 'animate-spin' : phase === 'ready' ? 'scale-110' : ''
          }`}
          style={{ fontVariationSettings: "'FILL' 1", animationDuration: '0.6s' }}
        >
          {phase === 'ready' ? 'check_circle' : 'casino'}
        </span>
        <h2 className="font-headline text-2xl font-extrabold text-on-surface text-center">
          {phase === 'shuffling' && 'Realizando el sorteo...'}
          {phase === 'revealing' && 'Los temas son...'}
          {phase === 'ready'     && '¡Empieza el simulacro!'}
        </h2>
      </div>

      {/* Temas revelándose */}
      <div className="w-full max-w-md space-y-3">
        {mock.drawn_topics.map((t, i) => (
          <div
            key={t.id}
            className={`bg-surface-container-lowest rounded-xl px-5 py-4 flex items-center gap-4 transition-all duration-500 ${
              i < visibleCount
                ? 'opacity-100 translate-y-0'
                : 'opacity-0 translate-y-4 pointer-events-none'
            }`}
          >
            <span className="text-2xl font-black font-headline text-primary/30 w-8 shrink-0 text-right">
              {t.topic_number}
            </span>
            <div className="min-w-0">
              <p className="text-sm font-semibold text-on-surface truncate">{t.title}</p>
              {t.category && <p className="text-xs text-on-surface-variant">{t.category}</p>}
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}

// ─── Paso 1: Configuración ────────────────────────────────────────────────────

const DURATION_OPTIONS = [
  { label: '30 min', value: 30 },
  { label: '1 h',    value: 60 },
  { label: '1:30 h', value: 90 },
  { label: '2 h',    value: 120 },
  { label: '3 h',    value: 180 },
]

function ConfigStep({
  topics,
  topicsPerDraw,
  topicsToDevelop,
  onStart,
}: {
  topics: UserTopic[]
  topicsPerDraw: number
  topicsToDevelop: number
  onStart: (mock: MockExam, endsAt: number) => void
}) {
  const [selected, setSelected] = useState<Set<number>>(new Set(topics.map((t) => t.topic_id)))
  const [duration, setDuration] = useState(120)
  const [customDuration, setCustomDuration] = useState('')
  const { mutate, isPending, error } = useCreateMockExam()

  const durationMin = customDuration !== '' ? parseInt(customDuration, 10) : duration
  const allSelected = selected.size === topics.length

  function toggleAll() {
    setSelected(allSelected ? new Set() : new Set(topics.map((t) => t.topic_id)))
  }

  function toggleTopic(id: number) {
    setSelected((prev) => {
      const next = new Set(prev)
      next.has(id) ? next.delete(id) : next.add(id)
      return next
    })
  }

  function handleStart() {
    mutate(
      {
        topic_ids: [...selected],
        topics_per_draw: topicsPerDraw,
        topics_to_develop: topicsToDevelop,
        duration_minutes: durationMin,
      },
      { onSuccess: ({ mock_exam }) => onStart(mock_exam, Date.now() + mock_exam.duration_minutes * 60_000) },
    )
  }

  const canStart = selected.size >= topicsPerDraw && durationMin > 0 && !isNaN(durationMin)

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8 space-y-8">
      <div>
        <h2 className="text-2xl font-extrabold font-headline text-on-surface">Nuevo simulacro</h2>
        <p className="text-sm text-on-surface-variant mt-1">
          Se sortearán <strong>{topicsPerDraw}</strong> temas del pool seleccionado.
          Deberás desarrollar <strong>{topicsToDevelop}</strong>.
        </p>
      </div>

      {/* Duración */}
      <div className="space-y-3">
        <p className="text-sm font-semibold text-on-surface">Duración</p>
        <div className="flex flex-wrap gap-2">
          {DURATION_OPTIONS.map((opt) => (
            <button
              key={opt.value}
              type="button"
              onClick={() => { setDuration(opt.value); setCustomDuration('') }}
              className={`px-4 py-2 rounded-xl text-sm font-semibold transition-all active:scale-[0.97] ${
                duration === opt.value && customDuration === ''
                  ? 'signature-gradient text-on-primary'
                  : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
              }`}
            >
              {opt.label}
            </button>
          ))}
          <input
            type="number"
            min="1"
            placeholder="Personalizado (min)"
            value={customDuration}
            onChange={(e) => { setCustomDuration(e.target.value); setDuration(0) }}
            className="px-3 py-2 rounded-xl text-sm bg-surface-container text-on-surface border-0 outline-none focus:ring-2 focus:ring-primary w-44 placeholder:text-outline-variant"
          />
        </div>
      </div>

      {/* Temas */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <p className="text-sm font-semibold text-on-surface">
            Temas del pool <span className="text-on-surface-variant font-normal">({selected.size} seleccionados)</span>
          </p>
          <button
            type="button"
            onClick={toggleAll}
            className="text-sm font-semibold text-primary hover:underline"
          >
            {allSelected ? 'Deseleccionar todos' : 'Seleccionar todos'}
          </button>
        </div>

        <div className="max-h-72 overflow-y-auto rounded-xl border border-outline-variant/50 divide-y divide-outline-variant/30">
          {topics.map((t) => (
            <label
              key={t.id}
              className="flex items-center gap-3 px-4 py-3 cursor-pointer hover:bg-surface-container-low active:bg-surface-container transition-colors select-none"
            >
              <input
                type="checkbox"
                checked={selected.has(t.topic_id)}
                onChange={() => toggleTopic(t.topic_id)}
                className="w-4 h-4 accent-primary shrink-0"
              />
              <span className="text-xs font-black text-primary/50 w-6 shrink-0">{t.topic_number}</span>
              <span className="text-sm text-on-surface truncate">{t.title}</span>
              {t.status === 'mastered' && (
                <span className="material-symbols-outlined text-sm text-primary shrink-0" style={{ fontVariationSettings: "'FILL' 1" }}>
                  verified
                </span>
              )}
            </label>
          ))}
        </div>

        {selected.size < topicsPerDraw && (
          <p className="text-xs text-error">
            Necesitas al menos {topicsPerDraw} temas seleccionados para el sorteo.
          </p>
        )}
      </div>

      {error && (
        <p className="text-sm text-error">{error.message}</p>
      )}

      <button
        type="button"
        onClick={handleStart}
        disabled={!canStart || isPending}
        className="signature-gradient w-full py-3 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
      >
        {isPending ? 'Iniciando...' : 'Iniciar simulacro'}
        {!isPending && <span className="material-symbols-outlined text-base">play_arrow</span>}
      </button>
    </div>
  )
}

// ─── Paso 2: Timer activo ─────────────────────────────────────────────────────

function ActiveStep({ mock, endsAt, onFinish }: { mock: MockExam; endsAt: number; onFinish: () => void }) {
  const [timeUp, setTimeUp] = useState(false)

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8 space-y-8">
      {/* Timer */}
      <div className="bg-surface-container-lowest rounded-2xl p-8 text-center space-y-2">
        <p className="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-4">
          {timeUp ? '¡Tiempo agotado!' : 'Tiempo restante'}
        </p>
        <Countdown endsAt={endsAt} onFinish={() => setTimeUp(true)} />
        <p className="text-sm text-on-surface-variant mt-2">
          Duración total: {formatDuration(mock.duration_minutes)}
        </p>
      </div>

      {/* Temas sorteados */}
      <div className="space-y-3">
        <p className="text-sm font-semibold text-on-surface">
          Temas sorteados — desarrolla {mock.topics_to_develop} de {mock.topics_per_draw}
        </p>
        <div className="space-y-2">
          {mock.drawn_topics.map((t) => (
            <div key={t.id} className="bg-surface-container-lowest rounded-xl px-5 py-4 flex items-center gap-4">
              <span className="text-2xl font-black font-headline text-primary/30 w-8 shrink-0 text-right">
                {t.topic_number}
              </span>
              <div>
                <p className="text-sm font-semibold text-on-surface">{t.title}</p>
                {t.category && <p className="text-xs text-on-surface-variant mt-0.5">{t.category}</p>}
              </div>
            </div>
          ))}
        </div>
      </div>

      <button
        type="button"
        onClick={onFinish}
        className="w-full py-3 rounded-xl font-bold border-2 border-primary text-primary hover:bg-primary/5 transition-all active:scale-95 flex items-center justify-center gap-2"
      >
        <span className="material-symbols-outlined text-base">stop_circle</span>
        {timeUp ? 'Ver resultados' : 'Finalizar simulacro'}
      </button>
    </div>
  )
}

// ─── Paso 3: Resultados ───────────────────────────────────────────────────────

const SCORE_OPTIONS = [
  { value: 0, label: 'En blanco', color: 'text-on-surface-variant' },
  { value: 1, label: 'Muy mal',   color: 'text-error' },
  { value: 2, label: 'Mal',       color: 'text-tertiary' },
  { value: 3, label: 'Regular',   color: 'text-on-surface' },
  { value: 4, label: 'Bien',      color: 'text-secondary' },
  { value: 5, label: 'Muy bien',  color: 'text-primary' },
]

type TopicResult = { was_developed: boolean; performance_score: number }

function ResultsStep({ mock, onDone }: { mock: MockExam; onDone: () => void }) {
  const [results, setResults] = useState<Record<number, TopicResult>>(() =>
    Object.fromEntries(mock.drawn_topics.map((t) => [t.topic_id, { was_developed: false, performance_score: 3 }]))
  )
  const { mutate, isPending } = useCompleteMockExam()

  function toggle(topicId: number) {
    setResults((prev) => ({
      ...prev,
      [topicId]: { ...prev[topicId], was_developed: !prev[topicId].was_developed },
    }))
  }

  function setScore(topicId: number, score: number) {
    setResults((prev) => ({ ...prev, [topicId]: { ...prev[topicId], performance_score: score } }))
  }

  function handleSubmit() {
    mutate(
      {
        id: mock.id,
        payload: {
          results: mock.drawn_topics.map((t) => ({
            topic_id: t.topic_id,
            was_developed: results[t.topic_id]?.was_developed ?? false,
            performance_score: results[t.topic_id]?.performance_score,
          })),
        },
      },
      { onSuccess: () => onDone() },
    )
  }

  const developed = Object.values(results).filter((r) => r.was_developed).length

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8 space-y-6">
      <div>
        <h2 className="text-2xl font-extrabold font-headline text-on-surface">Resultados</h2>
        <p className="text-sm text-on-surface-variant mt-1">
          Marca qué temas desarrollaste y cómo te salieron.
        </p>
      </div>

      <div className="space-y-3">
        {mock.drawn_topics.map((t) => {
          const r = results[t.topic_id]
          return (
            <div key={t.id} className="bg-surface-container-lowest rounded-xl overflow-hidden">
              {/* Cabecera del tema */}
              <label className="flex items-center gap-4 px-5 py-4 cursor-pointer hover:bg-surface-container-low/50 active:bg-surface-container-low transition-colors select-none">
                <input
                  type="checkbox"
                  checked={r?.was_developed ?? false}
                  onChange={() => toggle(t.topic_id)}
                  className="w-5 h-5 accent-primary shrink-0"
                />
                <span className="text-xl font-black font-headline text-primary/30 w-7 shrink-0 text-right">
                  {t.topic_number}
                </span>
                <div className="flex-1 min-w-0">
                  <p className="text-sm font-semibold text-on-surface">{t.title}</p>
                  {t.category && <p className="text-xs text-on-surface-variant">{t.category}</p>}
                </div>
              </label>

              {/* Puntuación — solo si desarrollado */}
              {r?.was_developed && (
                <div className="border-t border-outline-variant/40 px-5 py-3 bg-surface-container-low/50">
                  <p className="text-xs font-semibold text-on-surface-variant mb-2">¿Cómo te ha salido?</p>
                  <div className="flex flex-wrap gap-2">
                    {SCORE_OPTIONS.map((opt) => (
                      <button
                        key={opt.value}
                        type="button"
                        onClick={() => setScore(t.topic_id, opt.value)}
                        className={`px-3 py-1.5 rounded-full text-xs font-bold transition-all ${
                          r.performance_score === opt.value
                            ? 'signature-gradient text-on-primary shadow-sm scale-105'
                            : `bg-surface-container ${opt.color} hover:bg-surface-container-high`
                        }`}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )
        })}
      </div>

      <div className="flex items-center justify-between text-sm text-on-surface-variant">
        <span>{developed} de {mock.topics_to_develop} temas desarrollados</span>
        {developed > mock.topics_to_develop && (
          <span className="text-tertiary font-semibold">Más de los requeridos</span>
        )}
      </div>

      <button
        type="button"
        onClick={handleSubmit}
        disabled={isPending}
        className="signature-gradient w-full py-3 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 flex items-center justify-center gap-2"
      >
        {isPending ? 'Guardando...' : 'Guardar resultados'}
        {!isPending && <span className="material-symbols-outlined text-base">check</span>}
      </button>
    </div>
  )
}

// ─── Lista de simulacros pasados ──────────────────────────────────────────────

function MockExamCard({ mock }: { mock: MockExam }) {
  const developed = mock.drawn_topics.filter((t) => t.was_developed).length
  const avgScore = developed > 0
    ? mock.drawn_topics.filter((t) => t.was_developed && t.performance_score !== null)
        .reduce((sum, t) => sum + (t.performance_score ?? 0), 0) / developed
    : null

  return (
    <div className="bg-surface-container-lowest rounded-xl px-5 py-4 transition-all hover:shadow-md hover:-translate-y-0.5">
      <div className="flex items-start justify-between gap-4 mb-3">
        <div>
          <p className="text-xs text-on-surface-variant">{mock.created_at ? formatDate(mock.created_at) : '—'}</p>
          <p className="text-sm font-semibold text-on-surface mt-0.5">
            {mock.topics_per_draw} temas sorteados · {formatDuration(mock.duration_minutes)}
          </p>
        </div>
        <span className={`px-2.5 py-1 rounded-full text-xs font-bold ${
          mock.status === 'completed'
            ? 'bg-primary/10 text-primary'
            : 'bg-surface-container-high text-on-surface-variant'
        }`}>
          {mock.status === 'completed' ? 'Completado' : 'En curso'}
        </span>
      </div>

      {mock.drawn_topics.length > 0 && (
        <div className="flex flex-wrap gap-1.5">
          {mock.drawn_topics.map((t) => (
            <span
              key={t.id}
              className={`text-xs px-2 py-0.5 rounded-full font-medium ${
                t.was_developed
                  ? 'bg-secondary-container text-on-secondary-container'
                  : 'bg-surface-container text-on-surface-variant'
              }`}
            >
              T{t.topic_number}
              {t.was_developed && t.performance_score !== null && ` · ${t.performance_score}/5`}
            </span>
          ))}
        </div>
      )}

      {avgScore !== null && (
        <p className="text-xs text-on-surface-variant mt-2">
          Media: <strong className="text-on-surface">{avgScore.toFixed(1)}/5</strong>
        </p>
      )}
    </div>
  )
}

// ─── Página principal ─────────────────────────────────────────────────────────

export function MockExams() {
  const { data: topicsData, isLoading: topicsLoading } = useTopics()
  const { data: examsData, isLoading: examsLoading } = useExams()
  const topics = topicsData?.topics ?? []
  const exams  = examsData?.exams  ?? []
  const { data: mocks = [], isLoading: mocksLoading } = useMockExams()
  const [view, setView] = useState<View>({ state: 'list' })

  const exam = exams[0] ?? null
  const topicsPerDraw   = exam?.topics_per_draw   ?? 3
  const topicsToDevelop = exam?.topics_to_develop ?? 1

  const isLoading = topicsLoading || examsLoading || mocksLoading

  if (isLoading) {
    return (
      <div className="max-w-2xl mx-auto px-6 py-8 space-y-2 animate-pulse">
        {Array.from({ length: 4 }).map((_, i) => <div key={i} className="h-20 bg-surface-container rounded-xl" />)}
      </div>
    )
  }

  if (view.state === 'config') {
    return (
      <ConfigStep
        topics={topics}
        topicsPerDraw={topicsPerDraw}
        topicsToDevelop={topicsToDevelop}
        onStart={(mock, endsAt) => setView({ state: 'drawing', mock, endsAt })}
      />
    )
  }

  if (view.state === 'drawing') {
    return (
      <DrawingScreen
        mock={view.mock}
        endsAt={view.endsAt}
        onDone={() => setView({ state: 'active', mock: view.mock, endsAt: view.endsAt })}
      />
    )
  }

  if (view.state === 'active') {
    return (
      <ActiveStep
        mock={view.mock}
        endsAt={view.endsAt}
        onFinish={() => setView({ state: 'results', mock: view.mock })}
      />
    )
  }

  if (view.state === 'results') {
    return (
      <ResultsStep
        mock={view.mock}
        onDone={() => setView({ state: 'list' })}
      />
    )
  }

  // ── List view ──
  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8">
      <div className="flex items-center justify-between mb-8">
        <div>
          <h1 className="text-3xl font-extrabold font-headline text-on-surface tracking-tight">Simulacros</h1>
          {exam && (
            <p className="text-sm text-on-surface-variant mt-1">
              {topicsPerDraw} temas por sorteo · {topicsToDevelop} a desarrollar
            </p>
          )}
          {!exam && (
            <p className="text-sm text-error mt-1">Configura tu examen primero para establecer el formato del sorteo.</p>
          )}
        </div>
        <button
          type="button"
          onClick={() => setView({ state: 'config' })}
          disabled={topics.length === 0}
          className="signature-gradient text-on-primary font-bold px-4 py-2.5 rounded-xl transition-all hover:scale-105 active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2 text-sm"
        >
          <span className="material-symbols-outlined text-base">add</span>
          Nuevo
        </button>
      </div>

      {mocks.length === 0 ? (
        <div className="flex flex-col items-center py-20 text-center">
          <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">quiz</span>
          <p className="text-lg font-bold text-on-surface">Aún no hay simulacros</p>
          <p className="text-sm text-on-surface-variant mt-1">Crea tu primer simulacro para practicar el formato del examen.</p>
        </div>
      ) : (
        <div className="space-y-3">
          {mocks.map((mock) => <MockExamCard key={mock.id} mock={mock} />)}
        </div>
      )}
    </div>
  )
}
