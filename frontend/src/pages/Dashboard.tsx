import { useState, useEffect, useRef, useMemo } from 'react'
import type { FormEvent, KeyboardEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useTopics, useCreateTopic, useCreateTopicsBatch } from '../hooks/useTopics'
import { useExams, useCreateExam } from '../hooks/useExams'
import { useStartSession, useCreateReview } from '../hooks/useStudySession'
import { usePreferences, useUpdatePreference } from '../hooks/usePreferences'
import { calcSuccessProb } from './MockExams'
import { useAppStore } from '../store/appStore'
import { useAuth } from '../context/AuthContext'
import { StudyModal } from '../components/StudyModal'
import { StudyTimer } from '../components/StudyTimer'
import { RatingModal } from '../components/RatingModal'
import { parseTopicList } from '../utils/parseTopicList'
import type { ParsedTopic } from '../utils/parseTopicList'
import type { UserTopic } from '../types'
import { navigate } from '../router'
import { startSession as startSessionApi } from '../services/studySessions'
import { createReview as createReviewApi } from '../services/topicReviews'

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
      {/* Input + botón + */}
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

      {/* Lista de temas ya añadidos */}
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

      {/* He terminado */}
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
    mutate({ topics: parsed }, { onSuccess: () => onDone() })
  }

  return (
    <div className="space-y-5">
      <p className="text-sm text-on-surface-variant leading-relaxed">
        Pega el temario de tu oposición. Usa numeración{' '}
        <code className="bg-surface-container px-1 rounded text-primary font-mono">1. 2. 3.</code>
        {' '}o viñetas{' '}
        <code className="bg-surface-container px-1 rounded text-primary font-mono">- • *</code>
        {' '}para separar los temas.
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
                <span className="text-sm text-on-surface truncate">{t.title}</span>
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

function OnboardingSection({ onDone }: { onDone: () => void }) {
  const [mode, setMode] = useState<'single' | 'bulk'>('bulk')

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
        {/* Tabs */}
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
    </div>
  )
}

// ─── Progreso inicial (onboarding) ───────────────────────────────────────────

const RATINGS_COMPACT = [
  { score: 0, emoji: '😶', label: 'Nada' },
  { score: 1, emoji: '😕', label: 'Poco' },
  { score: 2, emoji: '😐', label: 'Regular' },
  { score: 3, emoji: '🙂', label: 'Bien' },
  { score: 4, emoji: '😊', label: 'Muy bien' },
  { score: 5, emoji: '🤩', label: 'Perfecto' },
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
      next.set(topic.topic_id, rand < 0.1 ? 2 : rand < 0.3 ? 3 : rand < 0.65 ? 4 : 5)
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
      {/* Step indicator */}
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
        {/* Toolbar */}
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

        {/* Scale legend */}
        <div className="flex items-center gap-4 px-6 py-2.5 bg-surface-container-low border-b border-outline-variant/30 overflow-x-auto">
          <span className="text-xs text-on-surface-variant shrink-0">Escala:</span>
          {RATINGS_COMPACT.map((r) => (
            <span key={r.score} className="flex items-center gap-1 shrink-0 text-xs text-on-surface-variant">
              <span>{r.emoji}</span>
              <span>{r.label}</span>
            </span>
          ))}
        </div>

        {/* Topics list */}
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

        {/* Actions */}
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
  const { mutate, isPending, error } = useCreateExam()

  function handleSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    mutate(
      {
        name:               name.trim(),
        exam_date:          examDate || undefined,
        topics_per_draw:    topicsPerDraw    !== '' ? parseInt(topicsPerDraw, 10)    : undefined,
        topics_to_develop:  topicsToDevelop  !== '' ? parseInt(topicsToDevelop, 10)  : undefined,
      },
      { onSuccess: () => onDone() },
    )
  }

  return (
    <div className="flex flex-col items-center py-16 px-4">
      {/* Indicador de paso */}
      <div className="flex items-center gap-2 mb-10">
        <div className="flex items-center gap-1.5">
          <span className="w-7 h-7 rounded-full bg-primary/20 text-primary text-xs font-bold flex items-center justify-center">1</span>
          <span className="text-xs text-on-surface-variant font-medium">Temas</span>
        </div>
        <div className="w-8 h-px bg-outline-variant" />
        <div className="flex items-center gap-1.5">
          <span className="w-7 h-7 rounded-full bg-primary/20 text-primary text-xs font-bold flex items-center justify-center">2</span>
          <span className="text-xs text-on-surface-variant font-medium">Progreso</span>
        </div>
        <div className="w-8 h-px bg-outline-variant" />
        <div className="flex items-center gap-1.5">
          <span className="w-7 h-7 rounded-full signature-gradient text-on-primary text-xs font-bold flex items-center justify-center">3</span>
          <span className="text-xs text-on-surface font-semibold">Examen</span>
        </div>
      </div>

      <span
        className="material-symbols-outlined text-7xl text-primary/20 mb-6"
        style={{ fontVariationSettings: "'FILL' 1" }}
      >
        calendar_month
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        ¿Cuándo es tu examen?
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Con esta información el sistema puede calcular cuánto tiempo tienes para prepararte.
      </p>

      <div className="w-full max-w-lg bg-surface-container-lowest rounded-xl editorial-shadow overflow-hidden">
        <form onSubmit={handleSubmit} className="p-8 space-y-7">
          <div className="space-y-1.5">
            <label className="block text-sm font-semibold text-on-surface">
              Nombre del examen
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
            {isPending ? 'Guardando...' : 'Guardar y empezar'}
            {!isPending && (
              <span className="material-symbols-outlined text-base">arrow_forward</span>
            )}
          </button>
        </form>
      </div>
    </div>
  )
}

// ─── Check-in diario ─────────────────────────────────────────────────────────

const QUICK_OPTIONS = [1, 2, 3, 5, 8, 10]

function DailyCheckinScreen({ onDone }: { onDone: (goal: number) => void }) {
  const [selected, setSelected] = useState<number | null>(null)
  const [custom, setCustom] = useState('')
  const { mutate, isPending } = useUpdatePreference()

  const goal = selected !== null ? selected : (custom !== '' ? parseInt(custom, 10) : null)

  function handleConfirm() {
    if (!goal || goal < 1) return
    const today = new Date().toISOString().slice(0, 10)
    mutate({ key: 'daily_checkin_date', value: today }, {
      onSuccess: () => {
        mutate({ key: 'daily_topics_goal', value: String(goal) }, {
          onSuccess: () => onDone(goal),
        })
      },
    })
  }

  function handleQuickSelect(n: number) {
    setSelected(n)
    setCustom('')
  }

  function handleCustomChange(e: React.ChangeEvent<HTMLInputElement>) {
    setCustom(e.target.value)
    setSelected(null)
  }

  return (
    <div className="flex flex-col items-center py-16 px-4">
      <span
        className="material-symbols-outlined text-7xl text-primary/20 mb-6"
        style={{ fontVariationSettings: "'FILL' 1" }}
      >
        today
      </span>
      <h2 className="font-headline text-2xl font-extrabold text-on-surface mb-2 text-center">
        ¿Cuántos temas puedes estudiar hoy?
      </h2>
      <p className="text-on-surface-variant text-center max-w-sm mb-10">
        Usaremos este número para prepararte el plan del día.
      </p>

      <div className="w-full max-w-lg bg-surface-container-lowest rounded-xl editorial-shadow p-8 space-y-8">
        {/* Opciones rápidas */}
        <div className="grid grid-cols-3 gap-3">
          {QUICK_OPTIONS.map((n) => (
            <button
              key={n}
              type="button"
              onClick={() => handleQuickSelect(n)}
              className={`py-4 rounded-xl text-2xl font-black font-headline transition-all active:scale-95 ${
                selected === n
                  ? 'signature-gradient text-on-primary shadow-lg shadow-primary/20 scale-105'
                  : 'bg-surface-container text-on-surface hover:bg-surface-container-high'
              }`}
            >
              {n}
            </button>
          ))}
        </div>

        {/* Input personalizado */}
        <div className="space-y-1.5">
          <label className="block text-sm font-semibold text-on-surface-variant">
            O escribe un número personalizado
          </label>
          <input
            type="number"
            value={custom}
            onChange={handleCustomChange}
            min="1"
            max="99"
            placeholder="Ej. 4"
            className="w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0"
          />
        </div>

        <button
          type="button"
          onClick={handleConfirm}
          disabled={!goal || goal < 1 || isPending}
          className="signature-gradient w-full py-3 px-6 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
        >
          {isPending ? 'Guardando...' : 'Empezar el día'}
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

// ─── Tarjeta de tema en el plan del día ───────────────────────────────────────

const SCORE_META: Record<number, { label: string; emoji: string; color: string }> = {
  0: { label: 'En blanco', emoji: '😶', color: 'text-error' },
  1: { label: 'Muy poco',  emoji: '😕', color: 'text-error' },
  2: { label: 'Regular',   emoji: '😐', color: 'text-tertiary' },
  3: { label: 'Bien',      emoji: '🙂', color: 'text-secondary' },
  4: { label: 'Muy bien',  emoji: '😊', color: 'text-primary' },
  5: { label: 'Perfecto',  emoji: '🤩', color: 'text-primary' },
}

function CompletedTopicCard({ topic, score }: { topic: UserTopic; score: number }) {
  const meta = SCORE_META[score] ?? SCORE_META[3]
  return (
    <div className="bg-surface-container-lowest rounded-xl flex items-stretch overflow-hidden opacity-80">
      <div className="w-1.5 bg-primary shrink-0" />
      <div className="p-6 flex flex-col sm:flex-row sm:items-center justify-between w-full gap-4">
        <div className="min-w-0">
          <div className="flex items-center gap-2 mb-2">
            <span
              className="material-symbols-outlined text-primary text-xl"
              style={{ fontVariationSettings: "'FILL' 1" }}
            >
              check_circle
            </span>
            <span className="text-xs font-black uppercase tracking-widest text-primary">Completado hoy</span>
          </div>
          <h4 className="text-lg font-bold font-headline text-on-surface">
            Tema {topic.topic_number}: {topic.title}
          </h4>
          {topic.category && (
            <p className="text-sm text-on-surface-variant mt-0.5">{topic.category}</p>
          )}
        </div>
        <div className="shrink-0 flex items-center gap-2 bg-surface-container rounded-xl px-4 py-2.5">
          <span className="text-xl leading-none">{meta.emoji}</span>
          <span className={`text-sm font-bold ${meta.color}`}>{meta.label}</span>
        </div>
      </div>
    </div>
  )
}

function TopicPlanCard({ topic, onStudy }: { topic: UserTopic; onStudy: (t: UserTopic) => void }) {
  return (
    <div className="bg-surface-container-lowest rounded-xl flex items-stretch overflow-hidden group transition-all hover:shadow-lg hover:shadow-primary/5 hover:-translate-y-0.5">
      <div className="w-1.5 bg-tertiary shrink-0" />
      <div className="p-6 flex flex-col sm:flex-row sm:items-center justify-between w-full gap-4">
        <div className="min-w-0">
          <div className="flex items-center gap-2 mb-2">
            <span className="material-symbols-outlined text-tertiary text-xl">recommend</span>
            <span className="text-xs font-black uppercase tracking-widest text-tertiary">Recomendado</span>
          </div>
          <h4 className="text-lg font-bold font-headline text-on-surface">
            Tema {topic.topic_number}: {topic.title}
          </h4>
          {topic.category && (
            <p className="text-sm text-on-surface-variant mt-0.5">{topic.category}</p>
          )}
        </div>
        <button
          type="button"
          onClick={() => onStudy(topic)}
          className="signature-gradient text-on-primary font-bold px-8 py-3 rounded-xl active:scale-95 transition-all hover:scale-[1.03] self-start sm:self-center shrink-0"
        >
          Estudiar
        </button>
      </div>
    </div>
  )
}

// ─── Vista principal del dashboard ────────────────────────────────────────────

function sortedPlanTopics(topics: UserTopic[], goal: number): UserTopic[] {
  const todayStr = new Date().toISOString().slice(0, 10)

  const due    = topics.filter((t) => !t.next_review_at || t.next_review_at.slice(0, 10) <= todayStr)
  const notDue = topics.filter((t) => t.next_review_at && t.next_review_at.slice(0, 10) > todayStr)

  const byNumber = (a: UserTopic, b: UserTopic) => a.topic_number - b.topic_number
  const byDate   = (a: UserTopic, b: UserTopic) => {
    const diff = new Date(a.next_review_at!).getTime() - new Date(b.next_review_at!).getTime()
    return diff !== 0 ? diff : a.topic_number - b.topic_number
  }

  return [...due.sort(byNumber), ...notDue.sort(byDate)].slice(0, goal)
}

function MainDashboard({
  topics,
  examDate,
  topicsPerDraw,
  topicsToDevelop,
  planTopics,
  completedToday,
  isAdmin,
  canAddMore,
  onStudy,
  onSimulate,
  isSimulating,
  onAddExtra,
}: {
  topics: UserTopic[]
  examDate: string | null
  topicsPerDraw: number | null
  topicsToDevelop: number | null
  planTopics: UserTopic[]
  completedToday: Map<number, number>
  isAdmin: boolean
  canAddMore: boolean
  onStudy: (topic: UserTopic) => void
  onSimulate: () => void
  isSimulating: boolean
  onAddExtra: () => void
}) {
  const mastered    = topics.filter((t) => t.status === 'mastered').length
  const inProgress  = topics.filter((t) => t.status === 'in_progress')
  // Weight each in-progress topic by its SM-2 interval relative to the mastery threshold (21 days),
  // capped at 0.9 so it never counts as "done" until actually mastered.
  const inProgressWeight = inProgress.reduce((sum, t) => sum + Math.min(t.interval_days / 21, 0.9), 0)
  const effectiveMastered = mastered + inProgressWeight
  const percentage  = topics.length > 0 ? Math.round((effectiveMastered / topics.length) * 100) : 0
  const daysLeft    = examDate ? calcDaysRemaining(examDate) : null

  const pendingCount   = planTopics.filter((t) => !completedToday.has(t.topic_id)).length
  const allCompleted   = planTopics.length > 0 && pendingCount === 0

  const successProb = (topicsPerDraw && topicsToDevelop)
    ? calcSuccessProb(topics.length, Math.round(effectiveMastered), topicsPerDraw, topicsToDevelop)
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

        {/* Progreso (2/3) */}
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

        {/* Días restantes (1/3) */}
        <div className="bg-surface-container-lowest p-8 rounded-xl flex flex-col justify-center text-center transition-all hover:shadow-lg hover:-translate-y-0.5">
          <p className="text-on-surface-variant font-medium mb-1 uppercase tracking-widest text-xs">
            Días restantes
          </p>
          {daysLeft !== null ? (
            <>
              <span className="text-6xl font-black font-headline text-on-surface tracking-tighter mb-2">
                {Math.max(daysLeft, 0)}
              </span>
              <p className="text-lg font-bold text-primary">días para el examen</p>
              {examDate && (
                <div className="mt-6 pt-6 border-t border-outline-variant/30">
                  <p className="text-sm text-on-surface-variant">
                    Examen el {formatExamDate(examDate)}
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

        {/* Probabilidad de éxito en el sorteo */}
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
                  {mastered} dominados · {inProgress.length} en progreso · {topicsPerDraw} salen · {topicsToDevelop} a desarrollar · {topics.length} totales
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

      {/* Plan del día */}
      {planTopics.length > 0 && (
        <section>
          <div className="flex items-center gap-3 mb-6 flex-wrap">
            <h3 className="text-2xl font-bold font-headline text-on-surface">Plan del día</h3>
            <span className="text-sm text-on-surface-variant">
              {allCompleted ? '¡Todo completado!' : `${pendingCount} de ${planTopics.length} pendientes`}
            </span>
            {isAdmin && (
              <button
                type="button"
                onClick={onSimulate}
                disabled={isSimulating || allCompleted}
                className="ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all disabled:opacity-40 disabled:cursor-not-allowed"
              >
                <span className="material-symbols-outlined text-sm">
                  {isSimulating ? 'hourglass_top' : 'auto_fix_high'}
                </span>
                {isSimulating ? 'Simulando...' : 'Simular resultados'}
              </button>
            )}
          </div>
          <div className="space-y-4">
            {planTopics.map((topic) => {
              const score = completedToday.get(topic.topic_id)
              return score !== undefined
                ? <CompletedTopicCard key={topic.id} topic={topic} score={score} />
                : <TopicPlanCard key={topic.id} topic={topic} onStudy={onStudy} />
            })}

            {allCompleted && canAddMore && (
              <button
                type="button"
                onClick={onAddExtra}
                className="w-full flex items-center justify-center gap-2 py-4 rounded-xl border-2 border-dashed border-outline-variant text-on-surface-variant hover:border-primary hover:text-primary hover:bg-primary/5 active:scale-[0.99] transition-all"
              >
                <span className="material-symbols-outlined text-xl">add_circle</span>
                <span className="text-sm font-semibold">Añadir tema extra</span>
              </button>
            )}
          </div>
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

type OnboardingStep = 'topics' | 'progress' | 'exam' | 'checkin' | 'done'

type StudyFlow =
  | { state: 'idle' }
  | { state: 'confirming'; topic: UserTopic }
  | { state: 'rating'; sessionId: number; topicTitle: string; topicNumber: number }

export function Dashboard() {
  const { data: topicsData, isLoading: topicsLoading, isError: topicsError } = useTopics()
  const { data: examsData, isLoading: examsLoading, isError: examsError } = useExams()
  const { data: prefsData, isLoading: prefsLoading } = usePreferences()
  const [step, setStep] = useState<OnboardingStep | null>(null)
  const [dailyGoal, setDailyGoal] = useState(3)

  const [frozenPlanIds, setFrozenPlanIds] = useState<number[] | null>(null)
  const [optimisticCompleted, setOptimisticCompleted] = useState<Map<number, number>>(new Map())
  const [simulating, setSimulating] = useState(false)

  const { user } = useAuth()
  const isAdmin = user?.role_name === 'admin'
  const queryClient = useQueryClient()

  const { mutate: updatePref } = useUpdatePreference()

  // Fuente de verdad: today_score viene directamente en cada tema desde la BD.
  // El overlay optimista cubre el instante entre submit y el re-fetch de temas.
  const completedToday = useMemo(() => {
    const map = new Map<number, number>()
    if (topicsData) {
      for (const t of topicsData.topics) {
        if (t.today_score !== null && t.today_score !== undefined) {
          map.set(t.topic_id, t.today_score)
        }
      }
    }
    optimisticCompleted.forEach((v, k) => map.set(k, v))
    return map
  }, [topicsData, optimisticCompleted])

  // Plan congelado derivado: busca los temas actuales por ID (datos frescos de la API)
  const frozenPlan: UserTopic[] | null = (frozenPlanIds && topicsData)
    ? frozenPlanIds
        .map((id) => topicsData.topics.find((t) => t.topic_id === id))
        .filter((t): t is UserTopic => t !== undefined)
    : null

  const { activeSession, setActiveSession, clearActiveSession } = useAppStore()
  const [studyFlow, setStudyFlow] = useState<StudyFlow>({ state: 'idle' })

  const { mutate: startSession, isPending: isStarting } = useStartSession()
  const { mutate: createReview, isPending: isSubmitting } = useCreateReview()

  const isLoading = topicsLoading || examsLoading || prefsLoading

  useEffect(() => {
    if (step !== null) return
    if (topicsData === undefined || examsData === undefined || prefsData === undefined) {
      if (topicsError || examsError) setStep('topics')
      return
    }
    if (topicsData.total === 0) {
      setStep('topics')
    } else if (examsData.total === 0) {
      if (prefsData.initial_progress_done === '1') {
        setStep('exam')
      } else {
        setStep('progress')
      }
    } else {
      const today = new Date().toISOString().slice(0, 10)
      if (prefsData.daily_checkin_date !== today) {
        setStep('checkin')
      } else {
        const saved = parseInt(prefsData.daily_topics_goal ?? '3', 10)
        setDailyGoal(isNaN(saved) || saved < 1 ? 3 : saved)
        setStep('done')
        // Restaurar plan congelado desde preferencias si es de hoy
        if (prefsData.daily_plan_date === today && prefsData.daily_plan_ids) {
          try {
            setFrozenPlanIds(JSON.parse(prefsData.daily_plan_ids) as number[])
          } catch {
            // datos corruptos → se recalculará en el siguiente efecto
          }
        }
      }
    }
  }, [topicsData, examsData, prefsData, topicsError, examsError, step])

  // Si no hay plan para hoy en prefs, calcula y guarda uno nuevo
  useEffect(() => {
    if (step === 'done' && topicsData && frozenPlanIds === null) {
      const ids = sortedPlanTopics(topicsData.topics, dailyGoal).map((t) => t.topic_id)
      setFrozenPlanIds(ids)
      updatePref({ key: 'daily_plan_date', value: new Date().toISOString().slice(0, 10) })
      updatePref({ key: 'daily_plan_ids', value: JSON.stringify(ids) })
    }
  }, [step, topicsData, dailyGoal, frozenPlanIds, updatePref])

  function handleProgressDone() {
    updatePref({ key: 'initial_progress_done', value: '1' })
    setStep('exam')
  }

  function handleAddExtraTopic() {
    if (!frozenPlanIds || !topicsData) return
    const planSet = new Set(frozenPlanIds)
    const today = new Date().toISOString().slice(0, 10)
    const available = [...topicsData.topics]
      .filter((t) => !planSet.has(t.topic_id))
      .sort((a, b) => {
        const aDue = !a.next_review_at || a.next_review_at.slice(0, 10) <= today
        const bDue = !b.next_review_at || b.next_review_at.slice(0, 10) <= today
        if (aDue && !bDue) return -1
        if (!aDue && bDue) return 1
        return a.topic_number - b.topic_number
      })
    if (available.length === 0) return
    const newIds = [...frozenPlanIds, available[0].topic_id]
    setFrozenPlanIds(newIds)
    updatePref({ key: 'daily_plan_ids', value: JSON.stringify(newIds) })
  }

  async function handleSimulateResults() {
    if (!frozenPlan) return
    const pending = frozenPlan.filter((t) => !completedToday.has(t.topic_id))
    if (pending.length === 0) return

    setSimulating(true)
    for (const topic of pending) {
      const rand = Math.random()
      const score = rand < 0.15 ? 3 : rand < 0.55 ? 4 : 5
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
    setStudyFlow({ state: 'confirming', topic })
  }

  function handleStartSession(pomodoroEnabled: boolean) {
    if (studyFlow.state !== 'confirming') return
    const topic = studyFlow.topic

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

  function handleFinishStudy() {
    if (!activeSession) return
    setStudyFlow({
      state:       'rating',
      sessionId:   activeSession.sessionId,
      topicTitle:  activeSession.topicTitle,
      topicNumber: activeSession.topicNumber,
    })
  }

  function handleSubmitRating(score: number, sessionId: number) {
    if (!activeSession) return
    const topicId = activeSession.topicId

    createReview(
      { topic_id: topicId, session_id: sessionId, performance_score: score },
      {
        onSuccess: () => {
          setOptimisticCompleted((prev) => new Map(prev).set(topicId, score))
          clearActiveSession()
          setStudyFlow({ state: 'idle' })
        },
      },
    )
  }

  return (
    <>
      {(isLoading || step === null) && <LoadingSkeleton />}
      {step === 'topics' && (
        <OnboardingSection onDone={() => setStep('progress')} />
      )}
      {step === 'progress' && topicsData && (
        <OnboardingProgress
          topics={topicsData.topics}
          onDone={handleProgressDone}
          isAdmin={isAdmin}
        />
      )}
      {step === 'exam' && (
        <ExamInfoForm onDone={() => setStep('checkin')} />
      )}
      {step === 'checkin' && (
        <DailyCheckinScreen onDone={(goal) => { setDailyGoal(goal); setStep('done') }} />
      )}
      {step === 'done' && topicsData && (
        <MainDashboard
          topics={topicsData.topics}
          examDate={examsData?.exams[0]?.exam_date ?? null}
          topicsPerDraw={examsData?.exams[0]?.topics_per_draw ?? null}
          topicsToDevelop={examsData?.exams[0]?.topics_to_develop ?? null}
          planTopics={frozenPlan ?? sortedPlanTopics(topicsData.topics, dailyGoal)}
          completedToday={completedToday}
          isAdmin={isAdmin}
          canAddMore={topicsData.topics.some((t) => !frozenPlanIds?.includes(t.topic_id))}
          onStudy={handleStudy}
          onSimulate={handleSimulateResults}
          isSimulating={simulating}
          onAddExtra={handleAddExtraTopic}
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

      {activeSession && (
        <StudyTimer
          session={activeSession}
          isPaused={studyFlow.state === 'rating'}
          onFinish={handleFinishStudy}
          onDiscard={() => { clearActiveSession(); setStudyFlow({ state: 'idle' }) }}
        />
      )}

      {studyFlow.state === 'rating' && (
        <RatingModal
          topicTitle={studyFlow.topicTitle}
          topicNumber={studyFlow.topicNumber}
          sessionId={studyFlow.sessionId}
          onSubmit={handleSubmitRating}
          isSubmitting={isSubmitting}
        />
      )}
    </>
  )
}
