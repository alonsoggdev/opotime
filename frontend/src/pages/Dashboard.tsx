import { useState, useEffect, useRef, useMemo, useCallback } from 'react'
import type { FormEvent, KeyboardEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useTopics, useCreateTopic, useCreateTopicsBatch } from '../hooks/useTopics'
import { useExams, useCreateExam } from '../hooks/useExams'
import { ExamFormatFields } from '../components/ExamFormatFields'
import {
  STATUS_OPTIONS, blocksFromTopics, examFormatPayload, examFormatValueFrom, formatMinutes, hasDevelopment, nextExam, toNumber, typeIcon, typeLabel,
} from '../utils/examFormat'
import type { ExamFormatValue } from '../utils/examFormat'
import { useStartSession, useCreateReview } from '../hooks/useStudySession'
import { usePreferences, useUpdatePreference } from '../hooks/usePreferences'
import { calcSuccessProb } from '../utils/successProb'
import { useAppStore } from '../store/appStore'
import { useAuth } from '../context/auth'
import { StudyModal } from '../components/StudyModal'
import { ReviewTestModal } from '../components/ReviewTestModal'
import { StudyHeatmap } from '../components/StudyHeatmap'
import { ForgettingCurve } from '../components/ForgettingCurve'
import { requestNotificationPermission } from '../utils/notifications'
import { formatScoreValue, scoreLevel } from '../utils/scoreScale'
import { parseTopicList } from '../utils/parseTopicList'
import type { ParsedTopic } from '../utils/parseTopicList'
import type { Exam, UserTopic } from '../types'
import { navigate } from '../navigation'
import { startSession as startSessionApi } from '../services/studySessions'
import { createReview as createReviewApi } from '../services/topicReviews'
import { buildDemoTopics } from '../data/demoTopics'
import { sortedPlanTopics } from '../utils/planUtils'
import { useTodayPlanDay } from '../hooks/useStudyPlan'
import { DAY_TYPE_STYLE } from '../utils/calendarStyles'
import type { PlanDay } from '../services/studyPlan'

// ─── Formulario de un tema a la vez ──────────────────────────────────────────

function SingleTopicForm({ onDone }: { onDone: () => void }) {
  const [title, setTitle] = useState('')
  const inputRef = useRef<HTMLInputElement>(null)
  const { mutate, isPending } = useCreateTopic()
  const { data } = useTopics()

  const topics = data?.topics ?? []

  function handleAdd() {
    const trimmed = title.trim()
    if (!trimmed || isPending) return
    mutate(
      { title: trimmed },
      {
        onSuccess: () => {
          setTitle('')
          inputRef.current?.focus()
        },
      },
    )
  }

  function handleKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'Enter') {
      e.preventDefault()
      handleAdd()
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex items-center gap-3">
        <input
          ref={inputRef}
          type="text"
          value={title}
          onChange={(e) => setTitle(e.target.value)}
          onKeyDown={handleKeyDown}
          placeholder="Nombre del tema..."
          autoFocus
          className="flex-grow bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
        />
        <button
          type="button"
          onClick={handleAdd}
          disabled={!title.trim() || isPending}
          className="signature-gradient w-9 h-9 rounded-full text-on-primary flex items-center justify-center shrink-0 transition-all hover:scale-110 active:scale-95 disabled:opacity-40 disabled:transform-none"
          aria-label="Añadir tema"
        >
          <span className="material-symbols-outlined text-xl">add</span>
        </button>
      </div>

      {topics.length > 0 && (
        <ul className="space-y-1.5 max-h-52 overflow-y-auto">
          {topics.map((t) => (
            <li key={t.id} className="flex items-center gap-2.5">
              <span
                className="material-symbols-outlined text-base text-primary shrink-0"
                style={{ fontVariationSettings: "'FILL' 1" }}
              >
                check_circle
              </span>
              <span className="text-sm text-on-surface">
                <span className="font-bold text-primary">{t.topic_number}.</span>{' '}
                {t.title}
              </span>
            </li>
          ))}
        </ul>
      )}

      {topics.length > 0 && (
        <button
          type="button"
          onClick={onDone}
          className="w-full py-3 px-6 rounded-xl font-bold border-2 border-primary text-primary hover:bg-primary/5 transition-all active:scale-95 flex items-center justify-center gap-2"
        >
          He terminado
          <span className="material-symbols-outlined text-base">arrow_forward</span>
        </button>
      )}
    </div>
  )
}

// ─── Formulario de pegado en bulk ─────────────────────────────────────────────

function BulkTopicForm({ onDone }: { onDone: () => void }) {
  const { mutate, isPending } = useCreateTopicsBatch()
  const [text, setText] = useState('')
  const [parsed, setParsed] = useState<ParsedTopic[] | null>(null)
  const [parseError, setParseError] = useState<string | null>(null)

  function handleAnalyze() {
    const result = parseTopicList(text)
    if (result.ok) {
      setParsed(result.topics)
      setParseError(null)
    } else {
      setParsed(null)
      setParseError(result.error)
    }
  }

  function handleImport() {
    if (!parsed) return
    setParseError(null)
    mutate(
      { topics: parsed },
      {
        onSuccess: () => onDone(),
        onError: (err) => setParseError(err instanceof Error && err.message ? err.message : 'No se pudieron importar los temas. Inténtalo de nuevo.'),
      },
    )
  }

  return (
    <div className="space-y-5">
      <p className="text-sm text-on-surface-variant leading-relaxed">
        Pega el temario de tu oposición. Usa numeración{' '}
        <code className="bg-surface-container px-1 rounded text-primary font-mono">1. 2. 3.</code>
        {' '}o viñetas{' '}
        <code className="bg-surface-container px-1 rounded text-primary font-mono">- • *</code>
        {' '}para separar los temas. Si hay cabeceras de bloque entre ellos, cada tema irá a su bloque.
      </p>

      <textarea
        value={text}
        onChange={(e) => { setText(e.target.value); setParsed(null); setParseError(null) }}
        rows={8}
        placeholder={`Ejemplo:\n1. Derecho Constitucional\n2. Derechos fundamentales\n3. El Gobierno y la Administración`}
        className="w-full bg-surface-container-low border border-outline-variant rounded-xl px-4 py-3 text-sm text-on-surface placeholder:text-outline-variant resize-none outline-none focus:outline-none focus:border-primary transition-colors"
      />

      <button
        type="button"
        onClick={handleAnalyze}
        disabled={!text.trim()}
        className="w-full py-3 px-6 rounded-xl font-bold border-2 border-outline-variant text-on-surface hover:bg-surface-container-high transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed"
      >
        Analizar lista
      </button>

      {parseError && (
        <div className="flex items-start gap-3 rounded-xl border border-error/20 bg-error-container px-4 py-3">
          <span className="material-symbols-outlined text-on-error-container text-xl shrink-0 mt-0.5">
            warning
          </span>
          <p className="text-sm text-on-error-container">{parseError}</p>
        </div>
      )}

      {parsed && (
        <div className="space-y-3">
          <div className="flex items-center justify-between">
            <p className="text-sm font-semibold text-on-surface">
              {parsed.length} temas detectados
            </p>
            <span className="text-xs text-on-surface-variant">Revisa antes de importar</span>
          </div>
          <ul className="max-h-48 overflow-y-auto rounded-xl border border-outline-variant divide-y divide-outline-variant/50">
            {parsed.map((t, i) => (
              <li key={i} className="flex items-center gap-3 px-4 py-2.5 bg-surface-container-lowest">
                <span className="text-xs font-bold text-primary w-6 shrink-0">{t.topic_number}</span>
                <span className="flex-1 min-w-0 text-sm text-on-surface truncate">{t.title}</span>
                {t.category && (
                  <span className="max-w-[40%] shrink-0 truncate rounded-full bg-surface-container px-2 py-0.5 text-[11px] text-on-surface-variant" title={t.category}>
                    {t.category}
                  </span>
                )}
              </li>
            ))}
          </ul>
          <button
            type="button"
            onClick={handleImport}
            disabled={isPending}
            className="signature-gradient w-full py-3 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none"
          >
            {isPending ? 'Importando...' : `Añadir ${parsed.length} temas`}
          </button>
        </div>
      )}
    </div>
  )
}

// ─── Sección de onboarding (sin temas aún) ────────────────────────────────────

function OnboardingSection({ onDone, isAdmin }: { onDone: () => void; isAdmin: boolean }) {
  const [mode, setMode] = useState<'single' | 'bulk'>('bulk')
  const { mutate: createBatch, isPending: isGenerating } = useCreateTopicsBatch()

  return (
    <div className="flex flex-col items-center py-16 px-4">
      <span className="material-symbols-outlined text-7xl text-primary/20 mb-6">
        auto_stories
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        Empieza añadiendo tus temas
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Añade los temas de tu oposición para que el sistema pueda organizar tu estudio.
      </p>

      <div className="w-full max-w-lg bg-surface-container-lowest rounded-xl editorial-shadow overflow-hidden">
        <div className="flex border-b border-outline-variant/50">
          {(['bulk', 'single'] as const).map((tab) => (
            <button
              key={tab}
              type="button"
              onClick={() => setMode(tab)}
              className={`flex-1 py-3.5 text-sm font-semibold transition-all active:scale-[0.97] ${
                mode === tab
                  ? 'text-primary border-b-2 border-primary -mb-px bg-surface-container-lowest'
                  : 'text-on-surface-variant hover:text-on-surface hover:bg-surface-container-low'
              }`}
            >
              {tab === 'single' ? (
                <span className="flex items-center justify-center gap-2">
                  <span className="material-symbols-outlined text-base">add</span>
                  Un tema
                </span>
              ) : (
                <span className="flex items-center justify-center gap-2">
                  <span className="material-symbols-outlined text-base">content_paste</span>
                  Pegar listado
                </span>
              )}
            </button>
          ))}
        </div>

        <div className="p-8">
          {mode === 'single'
            ? <SingleTopicForm onDone={onDone} />
            : <BulkTopicForm onDone={onDone} />}
        </div>
      </div>

      {/* Botón de generación rápida — solo admin */}
      {isAdmin && (
        <div className="mt-6 w-full max-w-lg">
          <div className="flex items-center gap-3 px-4 py-3 rounded-xl bg-secondary-container/40 border border-secondary/20">
            <span className="material-symbols-outlined text-secondary text-xl shrink-0">auto_fix_high</span>
            <div className="flex-1 min-w-0">
              <p className="text-xs font-bold text-secondary uppercase tracking-wider">Admin</p>
              <p className="text-xs text-on-surface-variant">Genera los 74 temas del temario con bloques aleatorios</p>
            </div>
            <button
              type="button"
              onClick={() => createBatch({ topics: buildDemoTopics() }, { onSuccess: () => onDone() })}
              disabled={isGenerating}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all disabled:opacity-50 disabled:cursor-not-allowed shrink-0"
            >
              {isGenerating
                ? <span className="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                : <span className="material-symbols-outlined text-sm">bolt</span>}
              {isGenerating ? 'Generando...' : 'Generar temas'}
            </button>
          </div>
        </div>
      )}
    </div>
  )
}

// ─── Progreso inicial (onboarding) ───────────────────────────────────────────

const RATINGS_COMPACT = [
  { score: 0,  emoji: '😶', label: 'Nada' },
  { score: 2,  emoji: '😕', label: 'Muy poco' },
  { score: 4,  emoji: '😐', label: 'Regular' },
  { score: 6,  emoji: '🙂', label: 'Bien' },
  { score: 8,  emoji: '😊', label: 'Muy bien' },
  { score: 10, emoji: '🤩', label: 'Perfecto' },
] as const

function OnboardingProgress({
  topics,
  onDone,
  isAdmin,
}: {
  topics: UserTopic[]
  onDone: () => void
  isAdmin: boolean
}) {
  const [scores, setScores] = useState<Map<number, number>>(new Map())
  const [isSaving, setIsSaving] = useState(false)
  const queryClient = useQueryClient()

  function toggleScore(topicId: number, score: number) {
    setScores((prev) => {
      const next = new Map(prev)
      if (next.get(topicId) === score) {
        next.delete(topicId)
      } else {
        next.set(topicId, score)
      }
      return next
    })
  }

  function handleRandomize() {
    const next = new Map<number, number>()
    for (const topic of topics) {
      const rand = Math.random()
      next.set(topic.topic_id, rand < 0.1 ? 4 : rand < 0.3 ? 6 : rand < 0.65 ? 8 : 10)
    }
    setScores(next)
  }

  async function handleSave() {
    if (isSaving) return
    setIsSaving(true)
    for (const topic of topics) {
      const score = scores.get(topic.topic_id)
      if (score !== undefined) {
        try {
          await createReviewApi({ topic_id: topic.topic_id, performance_score: score })
        } catch {
          // skip failed topics silently
        }
      }
    }
    setIsSaving(false)
    void queryClient.invalidateQueries({ queryKey: ['topics'] })
    onDone()
  }

  const scoredCount = scores.size

  return (
    <div className="flex flex-col items-center py-16 px-4">
      <div className="flex items-center gap-2 mb-10">
        <div className="flex items-center gap-1.5">
          <span className="w-7 h-7 rounded-full bg-primary/20 text-primary text-xs font-bold flex items-center justify-center">
            1
          </span>
          <span className="text-xs text-on-surface-variant font-medium">Temas</span>
        </div>
        <div className="w-8 h-px bg-outline-variant" />
        <div className="flex items-center gap-1.5">
          <span className="w-7 h-7 rounded-full signature-gradient text-on-primary text-xs font-bold flex items-center justify-center">
            2
          </span>
          <span className="text-xs text-on-surface font-semibold">Progreso</span>
        </div>
      </div>

      <span
        className="material-symbols-outlined text-7xl text-primary/20 mb-6"
        style={{ fontVariationSettings: "'FILL' 1" }}
      >
        history_edu
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        ¿Ya has estudiado algún tema?
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Marca tu nivel en los temas que ya hayas trabajado para que el sistema arranque con datos reales. Puedes omitir este paso.
      </p>

      <div className="w-full max-w-2xl bg-surface-container-lowest rounded-xl editorial-shadow overflow-hidden">
        <div className="flex items-center justify-between px-6 py-4 border-b border-outline-variant/50">
          <p className="text-sm text-on-surface-variant">
            {scoredCount > 0
              ? `${scoredCount} tema${scoredCount !== 1 ? 's' : ''} marcado${scoredCount !== 1 ? 's' : ''}`
              : 'Ningún tema marcado aún'}
          </p>
          {isAdmin && (
            <button
              type="button"
              onClick={handleRandomize}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all"
            >
              <span className="material-symbols-outlined text-sm">auto_fix_high</span>
              Generar datos al azar
            </button>
          )}
        </div>

        <div className="flex items-center gap-4 px-6 py-2.5 bg-surface-container-low border-b border-outline-variant/30 overflow-x-auto">
          <span className="text-xs text-on-surface-variant shrink-0">Escala:</span>
          {RATINGS_COMPACT.map((r) => (
            <span key={r.score} className="flex items-center gap-1 shrink-0 text-xs text-on-surface-variant">
              <span>{r.emoji}</span>
              <span>{r.label}</span>
            </span>
          ))}
        </div>

        <ul className="divide-y divide-outline-variant/30 max-h-[420px] overflow-y-auto">
          {topics.map((topic) => {
            const selected = scores.get(topic.topic_id)
            return (
              <li key={topic.id} className="flex items-center gap-3 px-5 py-2.5">
                <span className="text-xs font-bold text-primary w-6 shrink-0 text-right">
                  {topic.topic_number}.
                </span>
                <span className="text-sm text-on-surface flex-1 min-w-0 truncate">{topic.title}</span>
                <div className="flex items-center gap-0.5 shrink-0">
                  {RATINGS_COMPACT.map((r) => (
                    <button
                      key={r.score}
                      type="button"
                      onClick={() => toggleScore(topic.topic_id, r.score)}
                      title={r.label}
                      className={`w-8 h-8 rounded-lg flex items-center justify-center text-base transition-all active:scale-90 ${
                        selected === r.score
                          ? 'bg-primary/20 ring-2 ring-primary scale-110'
                          : 'hover:bg-surface-container-high'
                      }`}
                    >
                      {r.emoji}
                    </button>
                  ))}
                </div>
              </li>
            )
          })}
        </ul>

        <div className="flex items-center gap-3 px-6 py-5 border-t border-outline-variant/50">
          <button
            type="button"
            onClick={onDone}
            disabled={isSaving}
            className="px-5 py-2.5 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high active:scale-[0.97] transition-all disabled:opacity-50"
          >
            Omitir
          </button>
          <button
            type="button"
            onClick={scoredCount > 0 ? handleSave : onDone}
            disabled={isSaving}
            className="flex-1 signature-gradient py-3 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
          >
            {isSaving ? 'Guardando...' : 'Guardar y continuar'}
            {!isSaving && <span className="material-symbols-outlined text-base">arrow_forward</span>}
          </button>
        </div>
      </div>
    </div>
  )
}

// ─── Formulario de datos del examen ──────────────────────────────────────────

function ExamInfoForm({ onDone }: { onDone: () => void }) {
  const [name, setName] = useState('')
  const [examDate, setExamDate] = useState('')
  const [topicsPerDraw, setTopicsPerDraw] = useState('')
  const [topicsToDevelop, setTopicsToDevelop] = useState('')
  const [format, setFormat] = useState<ExamFormatValue>(() => examFormatValueFrom(null))
  const { mutate, isPending, error } = useCreateExam()
  const { data: topicsData } = useTopics()
  const blocks = useMemo(() => blocksFromTopics(topicsData?.topics ?? []), [topicsData])
  const withDevelopment = hasDevelopment(format.type)

  function handleSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    mutate(
      {
        // El nombre es el de la convocatoria (proceso); la prueba toma el de su tipo
        process_name:       name.trim(),
        exam_date:          examDate || undefined,
        topics_per_draw:    withDevelopment && topicsPerDraw   !== '' ? parseInt(topicsPerDraw, 10)   : undefined,
        topics_to_develop:  withDevelopment && topicsToDevelop !== '' ? parseInt(topicsToDevelop, 10) : undefined,
        ...examFormatPayload(format),
      },
      { onSuccess: () => onDone() },
    )
  }

  return (
    <div className="flex flex-col items-center py-16 px-4">
      <div className="flex items-center gap-2 mb-10">
        {[
          { n: 1, label: 'Temas', done: true },
          { n: 2, label: 'Progreso', done: true },
          { n: 3, label: 'Pruebas', active: true },
        ].map((s, i, arr) => (
          <div key={s.n} className="flex items-center gap-2">
            <div className="flex items-center gap-1.5">
              <span className={`w-7 h-7 rounded-full ${s.active ? 'signature-gradient text-on-primary' : 'bg-primary/20 text-primary'} text-xs font-bold flex items-center justify-center`}>{s.n}</span>
              <span className={`text-xs font-${s.active ? 'semibold' : 'medium'} ${s.active ? 'text-on-surface' : 'text-on-surface-variant'}`}>{s.label}</span>
            </div>
            {i < arr.length - 1 && <div className="w-8 h-px bg-outline-variant" />}
          </div>
        ))}
      </div>

      <span
        className="material-symbols-outlined text-7xl text-primary/20 mb-6"
        style={{ fontVariationSettings: "'FILL' 1" }}
      >
        calendar_month
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        ¿Cuándo es tu primera prueba?
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Con esta información el sistema puede calcular cuánto tiempo tienes para prepararte.
        Podrás añadir el resto de pruebas de tu oposición en Mi proceso.
      </p>

      <div className="w-full max-w-lg bg-surface-container-lowest rounded-xl editorial-shadow overflow-hidden">
        <form onSubmit={handleSubmit} className="p-8 space-y-7">
          <div className="space-y-1.5">
            <label className="block text-sm font-semibold text-on-surface">
              Nombre de la convocatoria
            </label>
            <input
              type="text"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Ej. Auxiliar Administrativo del Estado"
              required
              autoFocus
              className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
            />
          </div>

          <div className="space-y-1.5">
            <label className="block text-sm font-semibold text-on-surface">
              Fecha del examen{' '}
              <span className="font-normal text-outline-variant">(opcional)</span>
            </label>
            <input
              type="date"
              value={examDate}
              onChange={(e) => setExamDate(e.target.value)}
              className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface outline-none focus:outline-none focus:ring-0"
            />
          </div>

          <ExamFormatFields value={format} onChange={setFormat} variant="underline" blocks={blocks} />

          {withDevelopment && (
            <div className="grid grid-cols-2 gap-6">
              <div className="space-y-1.5">
                <label className="block text-sm font-semibold text-on-surface">
                  Temas que salen en el sorteo{' '}
                  <span className="font-normal text-outline-variant">(opcional)</span>
                </label>
                <input
                  type="number"
                  value={topicsPerDraw}
                  onChange={(e) => setTopicsPerDraw(e.target.value)}
                  min="1"
                  placeholder="Ej. 3"
                  className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                />
              </div>
              <div className="space-y-1.5">
                <label className="block text-sm font-semibold text-on-surface">
                  Temas a desarrollar{' '}
                  <span className="font-normal text-outline-variant">(opcional)</span>
                </label>
                <input
                  type="number"
                  value={topicsToDevelop}
                  onChange={(e) => setTopicsToDevelop(e.target.value)}
                  min="1"
                  placeholder="Ej. 1"
                  className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
                />
              </div>
            </div>
          )}

          {error && (
            <div className="flex items-start gap-3 rounded-xl border border-error/20 bg-error-container px-4 py-3">
              <span className="material-symbols-outlined text-on-error-container text-xl shrink-0 mt-0.5">
                warning
              </span>
              <p className="text-sm text-on-error-container">{error.message}</p>
            </div>
          )}

          <button
            type="submit"
            disabled={!name.trim() || isPending}
            className="signature-gradient w-full py-3 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
          >
            {isPending ? 'Guardando...' : 'Continuar'}
            {!isPending && (
              <span className="material-symbols-outlined text-base">arrow_forward</span>
            )}
          </button>
        </form>
      </div>
    </div>
  )
}

// ─── Preferencia: estudiar por bloques ───────────────────────────────────────

function BlockPreferenceScreen({ onDone }: { onDone: () => void }) {
  const { mutate, isPending } = useUpdatePreference()
  const [chosen, setChosen] = useState<'1' | '0' | null>(null)

  function handleConfirm() {
    if (!chosen) return
    mutate({ key: 'study_by_blocks', value: chosen }, { onSuccess: onDone })
  }

  return (
    <div className="flex flex-col items-center py-16 px-4">
      <div className="flex items-center gap-2 mb-10">
        {[
          { n: 1, label: 'Temas' },
          { n: 2, label: 'Progreso' },
          { n: 3, label: 'Pruebas' },
          { n: 4, label: 'Método', active: true },
        ].map((s, i, arr) => (
          <div key={s.n} className="flex items-center gap-2">
            <div className="flex items-center gap-1.5">
              <span className={`w-7 h-7 rounded-full ${s.active ? 'signature-gradient text-on-primary' : 'bg-primary/20 text-primary'} text-xs font-bold flex items-center justify-center`}>{s.n}</span>
              <span className={`text-xs font-${s.active ? 'semibold' : 'medium'} ${s.active ? 'text-on-surface' : 'text-on-surface-variant'} hidden sm:inline`}>{s.label}</span>
            </div>
            {i < arr.length - 1 && <div className="w-6 h-px bg-outline-variant" />}
          </div>
        ))}
      </div>

      <span
        className="material-symbols-outlined text-7xl text-primary/20 mb-6"
        style={{ fontVariationSettings: "'FILL' 1" }}
      >
        layers
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        ¿Cómo prefieres estudiar?
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Puedes cambiar esto en cualquier momento desde ajustes.
      </p>

      <div className="w-full max-w-lg space-y-4">
        <button
          type="button"
          onClick={() => setChosen('1')}
          className={`w-full flex items-start gap-4 p-6 rounded-2xl border-2 transition-all text-left ${
            chosen === '1'
              ? 'border-primary bg-primary/5 shadow-lg shadow-primary/10'
              : 'border-outline-variant hover:border-primary/40 hover:bg-surface-container-low'
          }`}
        >
          <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${chosen === '1' ? 'signature-gradient' : 'bg-surface-container-high'}`}>
            <span className={`material-symbols-outlined text-xl ${chosen === '1' ? 'text-on-primary' : 'text-on-surface-variant'}`} style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
          </div>
          <div>
            <p className="font-bold text-on-surface mb-1">Modo bloques</p>
            <p className="text-sm text-on-surface-variant leading-relaxed">
              Prioriza completar un bloque temático antes de pasar al siguiente. Dentro de cada bloque sigue siendo inteligente: elige los temas más urgentes primero.
            </p>
          </div>
          {chosen === '1' && (
            <span className="material-symbols-outlined text-primary text-xl shrink-0 mt-0.5">check_circle</span>
          )}
        </button>

        <button
          type="button"
          onClick={() => setChosen('0')}
          className={`w-full flex items-start gap-4 p-6 rounded-2xl border-2 transition-all text-left ${
            chosen === '0'
              ? 'border-primary bg-primary/5 shadow-lg shadow-primary/10'
              : 'border-outline-variant hover:border-primary/40 hover:bg-surface-container-low'
          }`}
        >
          <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${chosen === '0' ? 'signature-gradient' : 'bg-surface-container-high'}`}>
            <span className={`material-symbols-outlined text-xl ${chosen === '0' ? 'text-on-primary' : 'text-on-surface-variant'}`} style={{ fontVariationSettings: "'FILL' 1" }}>psychology</span>
          </div>
          <div>
            <p className="font-bold text-on-surface mb-1">Modo inteligente</p>
            <p className="text-sm text-on-surface-variant leading-relaxed">
              El sistema elige cada día los temas más urgentes de todo el temario sin tener en cuenta los bloques.
            </p>
          </div>
          {chosen === '0' && (
            <span className="material-symbols-outlined text-primary text-xl shrink-0 mt-0.5">check_circle</span>
          )}
        </button>

        <button
          type="button"
          onClick={handleConfirm}
          disabled={!chosen || isPending}
          className="signature-gradient w-full py-3.5 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
        >
          {isPending ? 'Guardando...' : 'Empezar a estudiar'}
          {!isPending && <span className="material-symbols-outlined text-base">arrow_forward</span>}
        </button>
      </div>
    </div>
  )
}

// ─── Helpers de fecha ─────────────────────────────────────────────────────────

function formatToday(): string {
  const s = new Intl.DateTimeFormat('es-ES', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(new Date())
  return s.charAt(0).toUpperCase() + s.slice(1)
}

function calcDaysRemaining(examDateStr: string): number {
  const [y, m, d] = examDateStr.split('-').map(Number)
  const exam = new Date(y, m - 1, d)
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  return Math.ceil((exam.getTime() - today.getTime()) / 86_400_000)
}

function formatExamDate(examDateStr: string): string {
  const [y, m, d] = examDateStr.split('-').map(Number)
  return new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(y, m - 1, d))
}

// sortedPlanTopics importado de src/utils/planUtils.ts

// ─── Modal para elegir temas del día ─────────────────────────────────────────

function ChooseTopicsModal({
  topics,
  currentIds,
  completedIds,
  studyByBlocks,
  onConfirm,
  onClose,
}: {
  topics: UserTopic[]
  currentIds: number[]
  completedIds: Set<number>
  studyByBlocks: boolean
  onConfirm: (ids: number[]) => void
  onClose: () => void
}) {
  const [selected, setSelected] = useState<Set<number>>(new Set(currentIds))
  const [search, setSearch] = useState('')
  const [filterBlock, setFilterBlock] = useState<string | null | 'all'>('all')
  const [viewMode, setViewMode] = useState<'number' | 'blocks'>('number')

  const todayStr = new Date().toISOString().slice(0, 10)

  // Distinct blocks
  const blocks = useMemo(() => {
    const seen = new Set<string>()
    const result: Array<{ key: string | null; label: string }> = []
    for (const t of topics) {
      const key = t.category ?? null
      const strKey = key ?? '__none__'
      if (!seen.has(strKey)) {
        seen.add(strKey)
        result.push({ key, label: key ?? 'Sin bloque' })
      }
    }
    return result.sort((a, b) => (a.key ?? '').localeCompare(b.key ?? ''))
  }, [topics])

  const hasBlocks = blocks.some((b) => b.key !== null)

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    return topics
      .filter((t) => {
        const matchSearch = !q || t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q)
        const matchBlock = filterBlock === 'all' || (t.category ?? null) === filterBlock
        return matchSearch && matchBlock
      })
      .sort((a, b) => a.topic_number - b.topic_number)
  }, [topics, search, filterBlock])

  function toggle(id: number) {
    if (completedIds.has(id)) return // can't remove completed topics
    setSelected((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id); else next.add(id)
      return next
    })
  }

  const isDue = (t: UserTopic) => !t.next_review_at || t.next_review_at.slice(0, 10) <= todayStr

  // Group by block when applicable
  const showGrouped = hasBlocks && !search && filterBlock === 'all' && viewMode === 'blocks'
  const groupedFiltered = useMemo(() => {
    if (!showGrouped) return null
    const groups = new Map<string | null, UserTopic[]>()
    for (const t of filtered) {
      const key = t.category ?? null
      if (!groups.has(key)) groups.set(key, [])
      groups.get(key)!.push(t)
    }
    return [...groups.entries()].sort(([a], [b]) => {
      if (a === null && b === null) return 0
      if (a === null) return 1
      if (b === null) return -1
      return a.localeCompare(b)
    })
  }, [filtered, showGrouped])

  function TopicItem({ t }: { t: UserTopic }) {
    const isSelected = selected.has(t.topic_id)
    const isCompleted = completedIds.has(t.topic_id)
    const due = isDue(t)

    return (
      <button
        type="button"
        onClick={() => toggle(t.topic_id)}
        disabled={isCompleted}
        className={`w-full flex items-center gap-3 px-4 py-3 text-left transition-all ${
          isCompleted
            ? 'opacity-60 cursor-default'
            : 'hover:bg-surface-container-low active:bg-surface-container cursor-pointer'
        } ${isSelected && !isCompleted ? 'bg-primary/5' : ''}`}
      >
        <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 transition-all ${
          isCompleted
            ? 'bg-primary border-primary'
            : isSelected
              ? 'bg-primary border-primary'
              : 'border-outline-variant'
        }`}>
          {(isSelected || isCompleted) && (
            <span className="material-symbols-outlined text-[14px] text-on-primary">check</span>
          )}
        </div>
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-2">
            <span className="text-xs font-bold text-primary shrink-0">{t.topic_number}.</span>
            <span className="text-sm text-on-surface truncate">{t.title}</span>
          </div>
          {t.category && (
            <span className="text-[11px] text-on-surface-variant">{t.category}</span>
          )}
        </div>
        <div className="flex items-center gap-1.5 shrink-0">
          {isCompleted && (
            <span className="text-[10px] font-bold text-primary bg-primary/10 px-2 py-0.5 rounded-full">Completado</span>
          )}
          {!isCompleted && due && t.status !== 'not_started' && (
            <span className="text-[10px] font-bold text-error bg-error/10 px-2 py-0.5 rounded-full">Pendiente</span>
          )}
          {!isCompleted && studyByBlocks && currentIds.includes(t.topic_id) && (
            <span className="text-[10px] font-bold text-tertiary bg-tertiary/10 px-2 py-0.5 rounded-full">Recomendado</span>
          )}
        </div>
      </button>
    )
  }

  return (
    <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/50 backdrop-blur-sm" onClick={onClose}>
      <div
        className="bg-surface w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl flex flex-col max-h-[90vh]"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Header */}
        <div className="flex items-center justify-between px-5 pt-5 pb-4 border-b border-outline-variant/20 shrink-0">
          <div>
            <h3 className="text-lg font-headline font-bold text-on-surface">Elige los temas de hoy</h3>
            <p className="text-xs text-on-surface-variant mt-0.5">{selected.size} temas seleccionados</p>
          </div>
          <div className="flex items-center gap-2">
            {hasBlocks && (
              <div className="flex items-center rounded-lg overflow-hidden border border-outline-variant/50">
                <button
                  type="button"
                  onClick={() => setViewMode('number')}
                  title="Ordenar por número"
                  className={`px-2.5 py-1.5 text-xs font-semibold transition-colors flex items-center gap-1 ${viewMode === 'number' ? 'bg-primary text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low'}`}
                >
                  <span className="material-symbols-outlined text-sm">format_list_numbered</span>
                  <span className="hidden sm:inline">Número</span>
                </button>
                <button
                  type="button"
                  onClick={() => setViewMode('blocks')}
                  title="Agrupar por bloques"
                  className={`px-2.5 py-1.5 text-xs font-semibold transition-colors flex items-center gap-1 ${viewMode === 'blocks' ? 'bg-primary text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low'}`}
                >
                  <span className="material-symbols-outlined text-sm" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
                  <span className="hidden sm:inline">Bloques</span>
                </button>
              </div>
            )}
            <button type="button" onClick={onClose} className="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container-high transition-colors">
              <span className="material-symbols-outlined text-xl">close</span>
            </button>
          </div>
        </div>

        {/* Search */}
        <div className="px-4 py-3 border-b border-outline-variant/10 shrink-0">
          <div className="relative">
            <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-sm">search</span>
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Buscar temas..."
              className="w-full pl-9 pr-4 py-2 bg-surface-container-low rounded-full text-sm outline-none"
            />
          </div>
          {/* Block filter */}
          {hasBlocks && (
            <div className="flex items-center gap-1.5 mt-2 flex-wrap">
              <button
                type="button"
                onClick={() => setFilterBlock('all')}
                className={`px-2.5 py-1 rounded-full text-xs font-semibold transition-all ${filterBlock === 'all' ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant'}`}
              >
                Todos
              </button>
              {blocks.map((b) => (
                <button
                  key={b.key ?? '__none__'}
                  type="button"
                  onClick={() => setFilterBlock(b.key)}
                  className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold transition-all ${filterBlock === b.key ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant'}`}
                >
                  {b.key && <span className="material-symbols-outlined text-[10px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>}
                  {b.label}
                </button>
              ))}
            </div>
          )}
        </div>

        {/* Topics list */}
        <div className="flex-1 overflow-y-auto divide-y divide-outline-variant/10">
          {showGrouped && groupedFiltered ? (
            groupedFiltered.map(([blockName, blockTopics]) => (
              <div key={blockName ?? '__none__'}>
                <div className="flex items-center gap-2 px-4 py-2 bg-surface-container-low/50 sticky top-0">
                  <span className="material-symbols-outlined text-primary text-[14px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
                  <span className="text-xs font-bold text-on-surface-variant uppercase tracking-wider">
                    {blockName ?? 'Sin bloque'}
                  </span>
                  <span className="text-xs text-outline-variant ml-auto">
                    {blockTopics.filter((t) => selected.has(t.topic_id)).length}/{blockTopics.length}
                  </span>
                </div>
                {blockTopics.map((t) => <TopicItem key={t.topic_id} t={t} />)}
              </div>
            ))
          ) : (
            filtered.map((t) => <TopicItem key={t.topic_id} t={t} />)
          )}
          {filtered.length === 0 && (
            <div className="py-12 text-center text-sm text-on-surface-variant">Sin resultados</div>
          )}
        </div>

        {/* Footer */}
        <div className="px-5 py-4 border-t border-outline-variant/20 flex items-center gap-3 shrink-0">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2.5 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high active:scale-[0.97] transition-all"
          >
            Cancelar
          </button>
          <button
            type="button"
            onClick={() => onConfirm([...selected])}
            disabled={selected.size === 0}
            className="flex-1 signature-gradient py-2.5 px-6 rounded-xl text-on-primary font-bold text-sm tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
          >
            <span className="material-symbols-outlined text-base">check_circle</span>
            Confirmar {selected.size} {selected.size === 1 ? 'tema' : 'temas'}
          </button>
        </div>
      </div>
    </div>
  )
}

// ─── Modal para registrar temas vistos en la academia ────────────────────────

function AcademiaModal({
  topics,
  alreadyMarkedIds,
  onConfirm,
  onClose,
  isSubmitting,
}: {
  topics: UserTopic[]
  alreadyMarkedIds: Set<number>
  onConfirm: (ids: number[]) => void
  onClose: () => void
  isSubmitting: boolean
}) {
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [search, setSearch] = useState('')

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    return topics
      .filter((t) => !q || t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q))
      .sort((a, b) => a.topic_number - b.topic_number)
  }, [topics, search])

  function toggle(id: number) {
    if (alreadyMarkedIds.has(id)) return
    setSelected((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id); else next.add(id)
      return next
    })
  }

  return (
    <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/50 backdrop-blur-sm" onClick={onClose}>
      <div
        className="bg-surface w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl flex flex-col max-h-[90vh]"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between px-5 pt-5 pb-4 border-b border-outline-variant/20 shrink-0">
          <div>
            <h3 className="text-lg font-headline font-bold text-on-surface">Vistos en la academia</h3>
            <p className="text-xs text-on-surface-variant mt-0.5">
              {selected.size} temas seleccionados · se marcan rápido, sin autoevaluación
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-outline hover:text-error transition-colors">
            <span className="material-symbols-outlined text-xl">close</span>
          </button>
        </div>

        <div className="px-5 pt-4 pb-2 shrink-0">
          <div className="relative">
            <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-lg pointer-events-none">
              search
            </span>
            <input
              type="text"
              placeholder="Buscar tema..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full pl-9 pr-4 py-2 rounded-xl border border-surface-container-highest bg-surface-container-low text-on-surface placeholder:text-outline-variant text-sm focus:outline-none focus:border-primary transition-colors"
            />
          </div>
        </div>

        <div className="flex-1 overflow-y-auto divide-y divide-outline-variant/20">
          {filtered.map((t) => {
            const isSelected = selected.has(t.topic_id)
            const isMarked = alreadyMarkedIds.has(t.topic_id)
            return (
              <button
                key={t.topic_id}
                type="button"
                onClick={() => toggle(t.topic_id)}
                disabled={isMarked}
                className={`w-full flex items-center gap-3 px-5 py-3 text-left transition-all ${
                  isMarked ? 'opacity-60 cursor-default' : 'hover:bg-surface-container-low active:bg-surface-container cursor-pointer'
                } ${isSelected && !isMarked ? 'bg-secondary/5' : ''}`}
              >
                <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 transition-all ${
                  isMarked || isSelected ? 'bg-secondary border-secondary' : 'border-outline-variant'
                }`}>
                  {(isSelected || isMarked) && (
                    <span className="material-symbols-outlined text-[14px] text-on-secondary">check</span>
                  )}
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-2">
                    <span className="text-xs font-bold text-secondary shrink-0">{t.topic_number}.</span>
                    <span className="text-sm text-on-surface truncate">{t.title}</span>
                  </div>
                </div>
                {isMarked && (
                  <span className="text-[10px] font-bold text-secondary bg-secondary/10 px-2 py-0.5 rounded-full shrink-0">
                    Ya marcado
                  </span>
                )}
              </button>
            )
          })}
          {filtered.length === 0 && (
            <p className="py-8 text-center text-sm text-on-surface-variant">Sin resultados</p>
          )}
        </div>

        <div className="p-5 border-t border-outline-variant/20 shrink-0">
          <button
            type="button"
            disabled={selected.size === 0 || isSubmitting}
            onClick={() => onConfirm([...selected])}
            className="w-full signature-gradient text-on-primary font-bold py-3 rounded-xl transition-all hover:scale-[1.01] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed text-sm"
          >
            {isSubmitting ? 'Guardando...' : `Marcar ${selected.size} ${selected.size === 1 ? 'tema' : 'temas'} como vistos`}
          </button>
        </div>
      </div>
    </div>
  )
}

// ─── Tarjeta de tema en el plan del día ───────────────────────────────────────

function blockLabel(topic: UserTopic, showBlocks: boolean): string | null {
  if (!showBlocks) return null
  return topic.category ?? 'Bloque por defecto'
}

function CompletedTopicCard({ topic, score, showBlocks, isAcademia }: { topic: UserTopic; score: number; showBlocks: boolean; isAcademia?: boolean }) {
  const meta = scoreLevel(score, 'review')
  const label = blockLabel(topic, showBlocks)
  return (
    <div className="bg-surface-container-lowest rounded-xl flex items-stretch overflow-hidden opacity-80">
      <div className={`w-1.5 shrink-0 ${isAcademia ? 'bg-secondary' : 'bg-primary'}`} />
      <div className="w-full min-w-0">
        <div className="p-6 flex flex-col sm:flex-row sm:items-center justify-between w-full gap-4">
        <div className="min-w-0">
          <div className="flex items-center gap-2 mb-2">
            <span
              className={`material-symbols-outlined text-xl ${isAcademia ? 'text-secondary' : 'text-primary'}`}
              style={{ fontVariationSettings: "'FILL' 1" }}
            >
              {isAcademia ? 'school' : 'check_circle'}
            </span>
            <span className={`text-xs font-black uppercase tracking-widest ${isAcademia ? 'text-secondary' : 'text-primary'}`}>
              {isAcademia ? 'Visto en la academia' : 'Completado hoy'}
            </span>
          </div>
          <h4 className="text-lg font-bold font-headline text-on-surface">
            Tema {topic.topic_number}: {topic.title}
          </h4>
          {label && (
            <p className="text-sm text-on-surface-variant mt-0.5">{label}</p>
          )}
        </div>
        {!isAcademia && (
          <div className="shrink-0 flex items-center gap-2 bg-surface-container rounded-xl px-4 py-2.5">
            <span className="text-xl leading-none">{meta.emoji}</span>
            <span className={`text-sm font-bold ${meta.textClass}`}>{meta.label}</span>
            <span className="text-xs font-semibold text-on-surface-variant tabular-nums">{formatScoreValue(score)}/10</span>
          </div>
        )}
        </div>
        <div className="px-6 pb-5">
          <ForgettingCurve topicId={topic.topic_id} collapsible compact />
        </div>
      </div>
    </div>
  )
}

function TopicPlanCard({ topic, onStudy, showBlocks, examNames, studyingTopicId }: {
  topic: UserTopic
  onStudy: (t: UserTopic) => void
  // Tema que se está estudiando ahora (null si ninguno): bloquea el resto de botones
  studyingTopicId: number | null
  showBlocks: boolean
  // Pruebas pendientes para las que cuenta el tema (solo con varias pruebas)
  examNames?: string
}) {
  const label = blockLabel(topic, showBlocks)
  const [reviewOpen, setReviewOpen] = useState(false)
  return (
    <div className="bg-surface-container-lowest rounded-xl flex items-stretch overflow-hidden group transition-all hover:shadow-lg hover:shadow-primary/5 hover:-translate-y-0.5">
      <div className="w-1.5 bg-tertiary shrink-0" />
      <div className="w-full min-w-0">
      <div className="p-6 flex flex-col sm:flex-row sm:items-center justify-between w-full gap-4">
        <div className="min-w-0">
          <div className="flex items-center gap-2 mb-2">
            <span className="material-symbols-outlined text-tertiary text-xl">recommend</span>
            <span className="text-xs font-black uppercase tracking-widest text-tertiary">Recomendado</span>
            {label && (
              <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full bg-surface-container-high text-on-surface-variant text-[10px] font-semibold">
                <span className="material-symbols-outlined text-[10px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
                {label}
              </span>
            )}
            {examNames && (
              <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full bg-secondary-container text-on-secondary-container text-[10px] font-semibold">
                <span className="material-symbols-outlined text-[10px]">event</span>
                {examNames}
              </span>
            )}
          </div>
          <h4 className="text-lg font-bold font-headline text-on-surface">
            Tema {topic.topic_number}: {topic.title}
          </h4>
        </div>
        <div className="flex flex-wrap items-center gap-2 self-start sm:self-center shrink-0">
          <button
            type="button"
            onClick={() => setReviewOpen(true)}
            disabled={studyingTopicId !== null}
            className="flex items-center gap-1.5 border border-primary/40 text-primary font-bold px-5 py-3 rounded-xl hover:bg-primary/5 active:scale-95 transition-all disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none"
          >
            <span className="material-symbols-outlined text-lg">quiz</span>
            Test de repaso
          </button>
          <button
            type="button"
            onClick={() => onStudy(topic)}
            disabled={studyingTopicId !== null}
            className="signature-gradient text-on-primary font-bold px-8 py-3 rounded-xl active:scale-95 transition-all hover:scale-[1.03] disabled:opacity-60 disabled:cursor-not-allowed disabled:transform-none"
          >
            {studyingTopicId === topic.topic_id ? 'Estudiando' : 'Estudiar'}
          </button>
        </div>
      </div>
      <div className="px-6 pb-5">
        <ForgettingCurve topicId={topic.topic_id} collapsible compact />
      </div>
      </div>
      {reviewOpen && <ReviewTestModal topic={topic} onClose={() => setReviewOpen(false)} />}
    </div>
  )
}

// ─── Pruebas del proceso ──────────────────────────────────────────────────────

// % del temario consolidado: dominados + peso de los que están en progreso según su intervalo
function consolidation(topics: UserTopic[]) {
  const mastered = topics.filter((t) => t.status === 'mastered').length
  const inProgress = topics.filter((t) => t.status === 'in_progress')
  const effectiveMastered = mastered + inProgress.reduce((sum, t) => sum + Math.min(t.interval_days / 21, 0.9), 0)
  const percentage = topics.length > 0 ? Math.round((effectiveMastered / topics.length) * 100) : 0
  return { mastered, inProgress, effectiveMastered, percentage }
}

function ExamProgressCard({ exam, topics, highlighted }: { exam: Exam; topics: UserTopic[]; highlighted: boolean }) {
  const examTopics = topics.filter((t) => exam.effective_topic_ids.includes(Number(t.topic_id)))
  const { percentage } = consolidation(examTopics)
  const days = exam.exam_date ? calcDaysRemaining(exam.exam_date) : null
  const status = STATUS_OPTIONS.find((s) => s.value === exam.status)
  const finished = exam.status !== 'pending'

  return (
    <div className={`bg-surface-container-lowest p-5 rounded-xl flex flex-col gap-3 ${highlighted ? 'ring-2 ring-primary/40' : ''} ${finished ? 'opacity-70' : ''}`}>
      <div className="flex items-start gap-2">
        <span className="material-symbols-outlined text-primary text-xl shrink-0">{typeIcon(exam.type)}</span>
        <div className="min-w-0 flex-1">
          <p className="text-sm font-bold text-on-surface truncate">{exam.position}. {exam.name}</p>
          <div className="flex items-center gap-1.5 flex-wrap mt-0.5">
            <span className="text-[11px] text-on-surface-variant">{typeLabel(exam.type)}</span>
            {exam.is_eliminatory && (
              <span className="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-error-container text-on-error-container">Eliminatoria</span>
            )}
            {finished && status && (
              <span className={`px-1.5 py-0.5 rounded-full text-[9px] font-bold ${status.cls}`}>{status.label}</span>
            )}
          </div>
        </div>
      </div>
      <div className="flex items-end justify-between gap-3">
        <div>
          {!finished && days !== null && days >= 0 ? (
            <>
              <span className="text-3xl font-black font-headline text-on-surface tracking-tighter">{days}</span>
              <span className="text-xs font-semibold text-primary ml-1">{days === 1 ? 'día' : 'días'}</span>
            </>
          ) : (
            <span className="text-xs text-on-surface-variant">
              {finished ? 'Prueba realizada' : exam.exam_date ? 'Fecha pasada' : 'Sin fecha'}
            </span>
          )}
        </div>
        {examTopics.length > 0 ? (
          <div className="text-right">
            <span className="text-xl font-black font-headline text-on-surface">{percentage}%</span>
            <p className="text-[10px] text-on-surface-variant">consolidado</p>
          </div>
        ) : exam.practice_minutes > 0 && (
          <div className="text-right">
            <span className="text-base font-black font-headline text-on-surface">{formatMinutes(exam.practice_minutes)}</span>
            <p className="text-[10px] text-on-surface-variant">de práctica</p>
          </div>
        )}
      </div>
      {exam.type === 'caso_practico' && exam.practice_count > 0 && (
        <p className="text-[11px] text-on-surface-variant">
          {exam.practice_count} {exam.practice_count === 1 ? 'caso resuelto' : 'casos resueltos'}
        </p>
      )}
      {examTopics.length > 0 && (
        <div className="w-full h-1.5 bg-surface-container-high rounded-full">
          <div className="h-full bg-primary rounded-full transition-all duration-700" style={{ width: `${percentage}%` }} />
        </div>
      )}
    </div>
  )
}

// ─── Vista principal del dashboard ────────────────────────────────────────────

// Lo que toca hoy en el calendario de estudio, enlazado con el calendario
function CalendarTodayStrip({ day }: { day: PlanDay }) {
  const style = DAY_TYPE_STYLE[day.type]
  const topics = day.topics.filter((t) => t.role === 'nuevo')

  return (
    <button
      type="button"
      onClick={() => navigate(`/calendario?date=${day.date}`)}
      className={`w-full mb-4 flex items-center gap-3 rounded-xl border px-4 py-3 text-left hover:brightness-95 active:scale-[0.995] transition-all ${style.cell}`}
    >
      <span className="material-symbols-outlined text-xl">{style.icon}</span>
      <span className="flex-1 min-w-0">
        <span className="block text-xs font-semibold uppercase tracking-wider opacity-70">Hoy en tu calendario</span>
        <span className="block text-sm font-bold truncate">
          {day.label}
          {topics.length > 0 && `: ${topics.map((t) => `T${t.number}${t.studied ? ' ✓' : ''}`).join(', ')}`}
          {topics.length === 0 && day.blocks.length > 0 && `: ${day.blocks.map((b) => b.name).join(', ')}`}
          {day.status === 'done' && ' · hecho'}
        </span>
      </span>
      <span className="text-xs font-semibold shrink-0 flex items-center gap-0.5">
        Ver calendario
        <span className="material-symbols-outlined text-base">chevron_right</span>
      </span>
    </button>
  )
}

function MainDashboard({
  topics,
  exams,
  planTopics,
  completedToday,
  academiaToday,
  studyByBlocks,
  isAdmin,
  canAddMore,
  onStudy,
  studyingTopicId,
  onSimulate,
  isSimulating,
  onCustomizePlan,
  onAddTopic,
  onRemoveTopic,
  canRemove,
  onOpenAcademia,
  calendarDay,
}: {
  topics: UserTopic[]
  exams: Exam[]
  planTopics: UserTopic[]
  completedToday: Map<number, number>
  academiaToday: Set<number>
  studyByBlocks: boolean
  isAdmin: boolean
  canAddMore: boolean
  onStudy: (topic: UserTopic) => void
  studyingTopicId: number | null
  onSimulate: () => void
  isSimulating: boolean
  onCustomizePlan: () => void
  onAddTopic: () => void
  onRemoveTopic: () => void
  canRemove: boolean
  onOpenAcademia: () => void
  // Lo que toca hoy en el calendario de estudio (null si no hay calendario)
  calendarDay: PlanDay | null
}) {
  const { mastered, inProgress, percentage } = consolidation(topics)

  // La próxima prueba da el contador principal; la probabilidad de sorteo sale de la prueba con
  // desarrollo más cercana y de su temario
  const upcoming   = nextExam(exams)
  const examDate   = upcoming?.exam_date ?? null
  const daysLeft   = examDate ? calcDaysRemaining(examDate) : null
  const multiExam  = exams.length > 1
  const drawExam   = hasDevelopment(upcoming?.type)
    ? upcoming
    : exams.find((e) => hasDevelopment(e.type) && e.status === 'pending') ?? null
  const drawTopics = drawExam ? topics.filter((t) => drawExam.effective_topic_ids.includes(Number(t.topic_id))) : topics
  const drawStats  = consolidation(drawTopics)
  const topicsPerDraw   = toNumber(drawExam?.topics_per_draw)
  const topicsToDevelop = toNumber(drawExam?.topics_to_develop)

  // Pruebas pendientes para las que cuenta cada tema del plan
  const examNamesByTopic = new Map<number, string>()
  if (multiExam) {
    for (const exam of exams.filter((e) => e.status === 'pending')) {
      for (const id of exam.effective_topic_ids) {
        const current = examNamesByTopic.get(id)
        examNamesByTopic.set(id, current ? `${current} · ${exam.name}` : exam.name)
      }
    }
  }

  const pendingCount   = planTopics.filter((t) => !completedToday.has(t.topic_id)).length
  const allCompleted   = planTopics.length > 0 && pendingCount === 0
  const planIds        = new Set(planTopics.map((t) => t.topic_id))
  const academiaExtra  = topics.filter((t) => academiaToday.has(t.topic_id) && !planIds.has(t.topic_id))
  // Mostrar etiquetas de bloque en tarjetas solo si hay bloques Y el modo está activo
  const hasBlocks      = topics.some((t) => t.category !== null)
  const showBlocks     = studyByBlocks && hasBlocks

  const successProb = (topicsPerDraw && topicsToDevelop)
    ? calcSuccessProb(drawTopics.length, Math.round(drawStats.effectiveMastered), topicsPerDraw, topicsToDevelop)
    : null

  return (
    <div className="max-w-5xl mx-auto px-6 py-10">

      {/* Cabecera */}
      <section className="mb-10">
        <h2 className="text-4xl font-extrabold font-headline tracking-tight text-on-surface">
          {formatToday()}
        </h2>
      </section>

      {/* Beta notice */}
      <div className="mb-8 flex items-start gap-4 bg-tertiary-fixed/20 border border-tertiary/30 rounded-xl px-5 py-4 transition-colors hover:bg-tertiary-fixed/30">
        <span
          className="material-symbols-outlined text-tertiary text-2xl shrink-0 mt-0.5"
          style={{ fontVariationSettings: "'FILL' 1" }}
        >
          science
        </span>
        <div className="min-w-0">
          <p className="text-sm font-bold text-on-surface mb-0.5">
            <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-black bg-tertiary/15 text-tertiary mr-2 uppercase tracking-wider">Beta</span>
            Estás usando una versión en desarrollo
          </p>
          <p className="text-sm text-on-surface-variant">
            Cualquier cambio, sugerencia, mejora o error puedes notificárnoslo a través de la{' '}
            <button
              type="button"
              onClick={() => navigate('/help')}
              className="text-primary font-semibold hover:underline"
            >
              sección de ayuda
            </button>
            .
          </p>
        </div>
      </div>

      {/* Bento: progreso + días restantes */}
      <section className="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">

        <div className="md:col-span-2 bg-surface-container-lowest p-8 rounded-xl relative overflow-hidden group transition-all hover:shadow-lg hover:shadow-primary/5 hover:-translate-y-0.5">
          <div className="absolute top-0 right-0 -mt-16 -mr-16 w-64 h-64 bg-primary/5 rounded-full blur-3xl group-hover:bg-primary/10 transition-colors pointer-events-none" />
          <span className="inline-flex px-3 py-1 bg-secondary-container text-on-secondary-container text-xs font-bold rounded-full uppercase tracking-wider mb-6">
            Progreso del temario
          </span>
          <div className="flex items-baseline gap-3 mb-2">
            <span className="text-7xl font-black font-headline text-on-surface tracking-tighter">
              {percentage}%
            </span>
            <span className="text-lg font-bold text-on-surface-variant">del temario consolidado</span>
          </div>
          <div className="w-full h-2 bg-surface-container-high rounded-full mt-4">
            <div
              className="h-full bg-primary rounded-full transition-all duration-700"
              style={{ width: `${percentage}%` }}
            />
          </div>
          <p className="text-sm text-on-surface-variant mt-3">
            {mastered} dominados · {inProgress.length} en progreso · {topics.length} total
          </p>
        </div>

        <div className="bg-surface-container-lowest p-8 rounded-xl flex flex-col justify-center text-center transition-all hover:shadow-lg hover:-translate-y-0.5">
          <p className="text-on-surface-variant font-medium mb-1 uppercase tracking-widest text-xs">
            Días restantes
          </p>
          {daysLeft !== null ? (
            <>
              <span className="text-6xl font-black font-headline text-on-surface tracking-tighter mb-2">
                {Math.max(daysLeft, 0)}
              </span>
              <p className="text-lg font-bold text-primary">
                {multiExam && upcoming ? `días para «${upcoming.name}»` : 'días para el examen'}
              </p>
              {examDate && (
                <div className="mt-6 pt-6 border-t border-outline-variant/30">
                  <p className="text-sm text-on-surface-variant">
                    {multiExam ? 'Prueba' : 'Examen'} el {formatExamDate(examDate)}
                  </p>
                </div>
              )}
            </>
          ) : (
            <>
              <span className="text-5xl font-black font-headline text-on-surface-variant/30 tracking-tighter mb-3">
                —
              </span>
              <p className="text-sm text-on-surface-variant">Sin fecha definida</p>
            </>
          )}
        </div>

        {successProb !== null && (
          <div className="md:col-span-3 bg-surface-container-lowest p-8 rounded-xl relative overflow-hidden group transition-all hover:shadow-lg hover:shadow-tertiary/5 hover:-translate-y-0.5">
            <div className="absolute top-0 left-0 -mt-10 -ml-10 w-48 h-48 bg-tertiary/5 rounded-full blur-3xl pointer-events-none" />
            <div className="flex flex-col sm:flex-row sm:items-center gap-6">
              <div className="flex-1">
                <span className="inline-flex px-3 py-1 bg-tertiary/10 text-tertiary text-xs font-bold rounded-full uppercase tracking-wider mb-4">
                  Probabilidad en el sorteo
                </span>
                <div className="flex items-baseline gap-3 mb-1">
                  <span className="text-5xl font-black font-headline text-on-surface tracking-tighter">
                    {Math.round(successProb * 100)}%
                  </span>
                  <span className="text-sm font-bold text-on-surface-variant">de sacar un tema que sabes</span>
                </div>
                <p className="text-xs text-on-surface-variant">
                  {multiExam && drawExam ? `${drawExam.name}: ` : ''}
                  {drawStats.mastered} dominados · {drawStats.inProgress.length} en progreso · {topicsPerDraw} salen · {topicsToDevelop} a desarrollar · {drawTopics.length} totales
                </p>
              </div>
              <div className="flex flex-col items-center gap-1 shrink-0">
                <div className="w-24 h-24 rounded-full relative">
                  <svg viewBox="0 0 36 36" className="w-full h-full -rotate-90">
                    <circle cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" strokeWidth="3" className="text-surface-container-high" />
                    <circle
                      cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" strokeWidth="3"
                      strokeDasharray={`${successProb * 100} 100`}
                      strokeLinecap="round"
                      className="text-tertiary transition-all duration-700"
                    />
                  </svg>
                  <span className="absolute inset-0 flex items-center justify-center text-sm font-black text-on-surface">
                    {Math.round(successProb * 100)}%
                  </span>
                </div>
              </div>
            </div>
          </div>
        )}

      </section>

      {/* Mapa de calor de estudio */}
      <StudyHeatmap />

      {/* Pruebas del proceso */}
      {multiExam && (
        <section className="mb-12">
          <h3 className="text-2xl font-bold font-headline text-on-surface mb-4">Tus pruebas</h3>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            {exams.map((exam) => (
              <ExamProgressCard key={exam.id} exam={exam} topics={topics} highlighted={exam.id === upcoming?.id} />
            ))}
          </div>
        </section>
      )}

      {/* Plan del día */}
      {planTopics.length > 0 && (
        <section>
          <div className="flex items-center gap-3 mb-6 flex-wrap">
            <div className="flex items-center gap-2">
              <h3 className="text-2xl font-bold font-headline text-on-surface">Plan del día</h3>
              {studyByBlocks && (
                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-primary/10 text-primary text-[10px] font-bold uppercase tracking-wider">
                  <span className="material-symbols-outlined text-[10px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
                  Modo bloques
                </span>
              )}
            </div>
            <span className="text-sm text-on-surface-variant">
              {allCompleted ? '¡Todo completado!' : `${pendingCount} de ${planTopics.length} pendientes`}
            </span>

            <div className="ml-auto flex items-center gap-2">
              {/* Añadir / quitar el tema más óptimo según el SM-2 */}
              <button
                type="button"
                onClick={onAddTopic}
                disabled={!canAddMore}
                title="Añade al plan el tema más urgente según el SM-2"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.97] transition-all disabled:opacity-40 disabled:cursor-not-allowed"
              >
                <span className="material-symbols-outlined text-sm">add</span>
                Añadir tema
              </button>
              <button
                type="button"
                onClick={onRemoveTopic}
                disabled={!canRemove}
                title="Quita del plan el tema pendiente menos urgente según el SM-2"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-red-600 text-white hover:bg-red-700 active:scale-[0.97] transition-all disabled:opacity-40 disabled:cursor-not-allowed"
              >
                <span className="material-symbols-outlined text-sm">remove</span>
                Quitar tema
              </button>

              {/* Botón personalizar plan */}
              <button
                type="button"
                onClick={onCustomizePlan}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest active:scale-[0.97] transition-all"
              >
                <span className="material-symbols-outlined text-sm">edit_calendar</span>
                Cambiar plan
              </button>

              {/* Botón vistos en la academia */}
              <button
                type="button"
                onClick={onOpenAcademia}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all"
              >
                <span className="material-symbols-outlined text-sm">school</span>
                Vistos en la academia
              </button>

              {isAdmin && (
                <button
                  type="button"
                  onClick={onSimulate}
                  disabled={isSimulating || allCompleted}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all disabled:opacity-40 disabled:cursor-not-allowed"
                >
                  <span className="material-symbols-outlined text-sm">
                    {isSimulating ? 'hourglass_top' : 'auto_fix_high'}
                  </span>
                  {isSimulating ? 'Simulando...' : 'Simular resultados'}
                </button>
              )}
            </div>
          </div>
          {calendarDay && <CalendarTodayStrip day={calendarDay} />}
          <div className="space-y-4">
            {planTopics.map((topic) => {
              const score = completedToday.get(topic.topic_id)
              return score !== undefined
                ? <CompletedTopicCard key={topic.id} topic={topic} score={score} showBlocks={showBlocks} isAcademia={academiaToday.has(topic.topic_id)} />
                : <TopicPlanCard key={topic.id} topic={topic} onStudy={onStudy} studyingTopicId={studyingTopicId} showBlocks={showBlocks} examNames={examNamesByTopic.get(Number(topic.topic_id))} />
            })}

            {allCompleted && canAddMore && (
              <button
                type="button"
                onClick={onCustomizePlan}
                className="w-full flex items-center justify-center gap-2 py-4 rounded-xl border-2 border-dashed border-outline-variant text-on-surface-variant hover:border-primary hover:text-primary hover:bg-primary/5 active:scale-[0.99] transition-all"
              >
                <span className="material-symbols-outlined text-xl">add_circle</span>
                <span className="text-sm font-semibold">Añadir temas extra</span>
              </button>
            )}
          </div>

          {academiaExtra.length > 0 && (
            <div className="mt-6 space-y-4">
              <p className="text-xs font-black uppercase tracking-widest text-on-surface-variant">
                También marcados hoy como vistos en la academia
              </p>
              {academiaExtra.map((topic) => (
                <CompletedTopicCard
                  key={topic.id}
                  topic={topic}
                  score={completedToday.get(topic.topic_id) ?? 3}
                  showBlocks={showBlocks}
                  isAcademia
                />
              ))}
            </div>
          )}
        </section>
      )}

    </div>
  )
}

// ─── Skeleton ─────────────────────────────────────────────────────────────────

function LoadingSkeleton() {
  return (
    <div className="py-8 px-4 max-w-3xl mx-auto space-y-2 animate-pulse">
      {Array.from({ length: 5 }).map((_, i) => (
        <div key={i} className="h-16 bg-surface-container rounded-xl" />
      ))}
    </div>
  )
}

// ─── Dashboard ────────────────────────────────────────────────────────────────

type OnboardingStep = 'topics' | 'progress' | 'exam' | 'blocks' | 'done'

type StudyFlow =
  | { state: 'idle' }
  | { state: 'confirming'; topic: UserTopic }

export function Dashboard() {
  const { data: topicsData, isLoading: topicsLoading, isError: topicsError } = useTopics()
  const { data: examsData, isLoading: examsLoading, isError: examsError } = useExams()
  const { data: prefsData, isLoading: prefsLoading } = usePreferences()
  const [step, setStep] = useState<OnboardingStep | null>(null)
  const [dailyGoal, setDailyGoal] = useState(3)

  const [frozenPlanIds, setFrozenPlanIds] = useState<number[] | null>(null)
  const [optimisticCompleted, setOptimisticCompleted] = useState<Map<number, number>>(new Map())
  const [simulating, setSimulating] = useState(false)
  const [showChooseModal, setShowChooseModal] = useState(false)
  const [showAcademiaModal, setShowAcademiaModal] = useState(false)

  const { user } = useAuth()
  const isAdmin = user?.role_name === 'admin'
  const queryClient = useQueryClient()

  const { mutate: updatePref } = useUpdatePreference()
  const { data: calendarDay, isFetched: calendarFetched } = useTodayPlanDay()

  const studyByBlocks = prefsData?.study_by_blocks === '1'

  const completedToday = useMemo(() => {
    const map = new Map<number, number>()
    if (topicsData) {
      for (const t of topicsData.topics) {
        if (t.today_score !== null && t.today_score !== undefined) {
          map.set(t.topic_id, Number(t.today_score))
        }
      }
    }
    optimisticCompleted.forEach((v, k) => map.set(k, v))
    return map
  }, [topicsData, optimisticCompleted])

  const academiaToday = useMemo(() => {
    const set = new Set<number>()
    if (topicsData) {
      for (const t of topicsData.topics) {
        if (t.today_source === 'academia') set.add(t.topic_id)
      }
    }
    return set
  }, [topicsData])

  const frozenPlan: UserTopic[] | null = (frozenPlanIds && topicsData)
    ? frozenPlanIds
        .map((id) => topicsData.topics.find((t) => t.topic_id === id))
        .filter((t): t is UserTopic => t !== undefined)
    : null

  const { activeSession, setActiveSession } = useAppStore()
  const [studyFlow, setStudyFlow] = useState<StudyFlow>({ state: 'idle' })

  const { mutate: startSession, isPending: isStarting } = useStartSession()
  const { mutateAsync: logAcademiaReview, isPending: isLoggingAcademia } = useCreateReview()

  const isLoading = topicsLoading || examsLoading || prefsLoading

  const exams = examsData?.exams ?? []

  // Los temas nuevos que tocan hoy en el calendario de estudio entran en el plan del día, una vez al día
  // (si luego se quitan a mano, no vuelven)
  const withCalendarTopics = useCallback((ids: number[], today: string): number[] => {
    if (!calendarDay || calendarDay.date !== today || prefsData?.daily_plan_calendar === today) return ids
    updatePref({ key: 'daily_plan_calendar', value: today })
    const known = new Set(topicsData?.topics.map((t) => t.topic_id) ?? [])
    const missing = calendarDay.topics
      .filter((t) => t.role === 'nuevo' && known.has(t.topic_id) && !ids.includes(t.topic_id))
      .map((t) => t.topic_id)
    if (missing.length === 0) return ids
    const merged = [...missing, ...ids]
    updatePref({ key: 'daily_plan_ids', value: JSON.stringify(merged) })
    return merged
  }, [calendarDay, prefsData, topicsData, updatePref])

  // Paso inicial (y plan del día guardado), una sola vez, cuando han llegado del servidor los temas, las pruebas,
  // las preferencias y el calendario. Es un efecto a propósito: withCalendarTopics guarda preferencias.
  /* eslint-disable react-hooks/set-state-in-effect */
  useEffect(() => {
    if (step !== null) return
    if (topicsData === undefined || examsData === undefined || prefsData === undefined || !calendarFetched) {
      if (topicsError || examsError) setStep('topics')
      return
    }
    // Progreso inicial: solo para quien aún no ha estudiado nada (las pruebas ya pueden venir del onboarding)
    const untouched = topicsData.topics.every((t) => t.status === 'not_started' && Number(t.study_count) === 0)
    if (topicsData.total === 0) {
      setStep('topics')
    } else if (prefsData.initial_progress_done !== '1' && untouched) {
      setStep('progress')
    } else if (examsData.total === 0) {
      setStep('exam')
    } else {
      const today = new Date().toISOString().slice(0, 10)
      const hasBlocksPref = ['0', '1'].includes(prefsData.study_by_blocks ?? '')
      const userHasBlocks = topicsData?.topics.some((t) => t.category !== null) ?? false
      if (!hasBlocksPref && userHasBlocks) {
        setStep('blocks')
      } else {
        const saved = parseInt(prefsData.daily_topics_goal ?? '3', 10)
        setDailyGoal(isNaN(saved) || saved < 1 ? 3 : saved)
        setStep('done')
        if (prefsData.daily_plan_date === today && prefsData.daily_plan_ids) {
          try {
            setFrozenPlanIds(withCalendarTopics(JSON.parse(prefsData.daily_plan_ids) as number[], today))
          } catch {
            // datos corruptos → se recalculará
          }
        }
      }
    }
  }, [topicsData, examsData, prefsData, topicsError, examsError, step, calendarFetched, withCalendarTopics])

  // Al llegar a "done" sin plan para hoy, se calcula y se guarda. Va en un efecto (y no en goToDone) para usar
  // las preferencias ya actualizadas: al elegir "estudiar por bloques", goToDone se llama desde el onSuccess
  // del guardado con las preferencias de antes.
  useEffect(() => {
    if (step === 'done' && topicsData && frozenPlanIds === null) {
      const today = new Date().toISOString().slice(0, 10)
      const sorted = sortedPlanTopics(topicsData.topics, dailyGoal, studyByBlocks, examsData?.exams).map((t) => t.topic_id)
      updatePref({ key: 'daily_plan_date', value: today })
      updatePref({ key: 'daily_plan_ids', value: JSON.stringify(sorted) })
      setFrozenPlanIds(withCalendarTopics(sorted, today))
    }
  }, [step, topicsData, examsData, dailyGoal, frozenPlanIds, updatePref, studyByBlocks, withCalendarTopics])
  /* eslint-enable react-hooks/set-state-in-effect */

  function handleProgressDone() {
    updatePref({ key: 'initial_progress_done', value: '1' })
    if ((examsData?.total ?? 0) === 0) {
      setStep('exam')
    } else {
      handleExamDone()
    }
  }

  function goToDone() {
    const saved = parseInt(prefsData?.daily_topics_goal ?? '3', 10)
    setDailyGoal(isNaN(saved) || saved < 1 ? 3 : saved)
    setStep('done')
  }

  function handleExamDone() {
    const hasBlocksPref = ['0', '1'].includes(prefsData?.study_by_blocks ?? '')
    const userHasBlocks = topicsData?.topics.some((t) => t.category !== null) ?? false
    if (!hasBlocksPref && userHasBlocks) {
      setStep('blocks')
    } else {
      goToDone()
    }
  }

  // Posición de cada tema en el orden óptimo del SM-2 (0 = el más urgente)
  function planRanking() {
    const ranked = sortedPlanTopics(topicsData?.topics ?? [], topicsData?.topics.length ?? 0, studyByBlocks, examsData?.exams)
    return new Map(ranked.map((t, i) => [t.topic_id, i]))
  }

  function savePlan(ids: number[]) {
    setFrozenPlanIds(ids)
    updatePref({ key: 'daily_plan_ids', value: JSON.stringify(ids) })
  }

  // Añade el tema más óptimo que aún no está en el plan
  function handleAddTopic() {
    const ids = frozenPlanIds ?? currentPlan.map((t) => t.topic_id)
    const rank = planRanking()
    const next = [...rank.entries()].filter(([id]) => !ids.includes(id)).sort((a, b) => a[1] - b[1])[0]
    if (next) savePlan([...ids, next[0]])
  }

  // Quita el tema pendiente menos óptimo (los ya hechos hoy y el que se está estudiando se quedan)
  function handleRemoveTopic() {
    const ids = frozenPlanIds ?? currentPlan.map((t) => t.topic_id)
    const rank = planRanking()
    const removable = ids
      .filter((id) => !completedToday.has(id) && id !== activeSession?.topicId)
      .sort((a, b) => (rank.get(b) ?? 0) - (rank.get(a) ?? 0))
    if (removable.length > 0 && ids.length > 1) savePlan(ids.filter((id) => id !== removable[0]))
  }

  function handleCustomizePlan() {
    setShowChooseModal(true)
  }

  function handlePlanConfirmed(ids: number[]) {
    setFrozenPlanIds(ids)
    updatePref({ key: 'daily_plan_ids', value: JSON.stringify(ids) })
    setShowChooseModal(false)
  }

  async function handleAcademiaConfirm(ids: number[]) {
    await Promise.all(
      ids.map((topic_id) => logAcademiaReview({ topic_id, performance_score: 6, source: 'academia' })),
    )
    setShowAcademiaModal(false)
  }

  async function handleSimulateResults() {
    if (!frozenPlan) return
    const pending = frozenPlan.filter((t) => !completedToday.has(t.topic_id))
    if (pending.length === 0) return

    setSimulating(true)
    for (const topic of pending) {
      const rand = Math.random()
      const score = rand < 0.15 ? 6 : rand < 0.55 ? 8 : 10
      try {
        const { session } = await startSessionApi({ topic_id: topic.topic_id, pomodoro_enabled: false })
        await createReviewApi({ topic_id: topic.topic_id, session_id: session.id, performance_score: score })
        setOptimisticCompleted((prev) => new Map(prev).set(topic.topic_id, score))
      } catch {
        // topic skipped
      }
    }
    setSimulating(false)
    void queryClient.invalidateQueries({ queryKey: ['topics'] })
  }

  function handleStudy(topic: UserTopic) {
    if (activeSession) return
    setStudyFlow({ state: 'confirming', topic })
  }

  function handleStartSession(pomodoroEnabled: boolean) {
    if (studyFlow.state !== 'confirming') return
    const topic = studyFlow.topic

    // El permiso de notificaciones hay que pedirlo desde un clic: avisan de cada cambio de fase
    if (pomodoroEnabled) void requestNotificationPermission()

    startSession(
      { topic_id: topic.topic_id, pomodoro_enabled: pomodoroEnabled },
      {
        onSuccess: ({ session }) => {
          setActiveSession({
            sessionId:       session.id,
            topicId:         topic.topic_id,
            topicTitle:      topic.title,
            topicNumber:     topic.topic_number,
            startedAt:       session.started_at,
            pomodoroEnabled,
            pomodoroOffset:  0,
          })
          setStudyFlow({ state: 'idle' })
        },
      },
    )
  }

  const currentPlan = frozenPlan ?? (topicsData ? sortedPlanTopics(topicsData.topics, dailyGoal, studyByBlocks, examsData?.exams) : [])

  return (
    <>
      {(isLoading || step === null) && <LoadingSkeleton />}
      {step === 'topics' && (
        <OnboardingSection onDone={() => setStep('progress')} isAdmin={isAdmin} />
      )}
      {step === 'progress' && topicsData && (
        <OnboardingProgress
          topics={topicsData.topics}
          onDone={handleProgressDone}
          isAdmin={isAdmin}
        />
      )}
      {step === 'exam' && (
        <ExamInfoForm onDone={handleExamDone} />
      )}
      {step === 'blocks' && (
        <BlockPreferenceScreen onDone={goToDone} />
      )}
      {step === 'done' && topicsData && (
        <MainDashboard
          topics={topicsData.topics}
          exams={exams}
          planTopics={currentPlan}
          completedToday={completedToday}
          academiaToday={academiaToday}
          studyByBlocks={studyByBlocks}
          isAdmin={isAdmin}
          canAddMore={topicsData.topics.some((t) => !frozenPlanIds?.includes(t.topic_id))}
          onStudy={handleStudy}
          studyingTopicId={activeSession?.topicId ?? null}
          onSimulate={handleSimulateResults}
          isSimulating={simulating}
          onCustomizePlan={handleCustomizePlan}
          onAddTopic={handleAddTopic}
          onRemoveTopic={handleRemoveTopic}
          canRemove={(frozenPlanIds ?? currentPlan.map((t) => t.topic_id)).length > 1
            && (frozenPlanIds ?? currentPlan.map((t) => t.topic_id)).some((id) => !completedToday.has(id) && id !== activeSession?.topicId)}
          onOpenAcademia={() => setShowAcademiaModal(true)}
          calendarDay={calendarDay ?? null}
        />
      )}

      {step === 'done' && topicsData && showChooseModal && (
        <ChooseTopicsModal
          topics={topicsData.topics}
          currentIds={frozenPlanIds ?? currentPlan.map((t) => t.topic_id)}
          completedIds={new Set([...completedToday.keys()])}
          studyByBlocks={studyByBlocks}
          onConfirm={handlePlanConfirmed}
          onClose={() => setShowChooseModal(false)}
        />
      )}

      {step === 'done' && topicsData && showAcademiaModal && (
        <AcademiaModal
          topics={topicsData.topics}
          alreadyMarkedIds={academiaToday}
          onConfirm={handleAcademiaConfirm}
          onClose={() => setShowAcademiaModal(false)}
          isSubmitting={isLoggingAcademia}
        />
      )}

      {studyFlow.state === 'confirming' && (
        <StudyModal
          topic={studyFlow.topic}
          onStart={handleStartSession}
          onClose={() => setStudyFlow({ state: 'idle' })}
          isStarting={isStarting}
        />
      )}
    </>
  )
}
