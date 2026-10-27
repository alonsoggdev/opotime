import { useCallback, useMemo, useState } from 'react'
import { useExams } from '../hooks/useExams'
import { useTopics } from '../hooks/useTopics'
import { usePractice, useCreatePractice, useDeletePractice } from '../hooks/usePractice'
import { ExamSelector } from '../components/ExamSelector'
import { TopicPicker } from '../components/TopicPicker'
import { Countdown } from './MockExams'
import { LANGUAGE_SKILL_OPTIONS, formatMinutes, toNumber, typeLabel } from '../utils/examFormat'
import type { CasePracticeConfig, Exam, LanguageConfig, LanguageSkill, PracticeSession, UserTopic } from '../types'

// Práctica de las pruebas sin simulacro propio: casos prácticos resueltos y sesiones de idioma.
// Los temas trabajados con su nota actualizan el plan de repasos (SM-2).

const SCORES = [0, 1, 2, 3, 4, 5]

const inputClass = 'w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors'
const labelClass = 'block text-xs font-semibold text-on-surface-variant mb-1.5'

function chipClass(active: boolean) {
  return `px-3 py-1.5 rounded-lg text-sm font-semibold transition-all active:scale-[0.97] ${
    active ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
  }`
}

function skillLabel(skill: LanguageSkill | null): string | null {
  return LANGUAGE_SKILL_OPTIONS.find((s) => s.value === skill)?.label ?? null
}

function configSummary(exam: Exam): string {
  if (exam.type === 'caso_practico') {
    const c = exam.config as CasePracticeConfig | null
    return [
      c?.cases_count && `${c.cases_count} casos propuestos`,
      c?.cases_to_choose && `resolver ${c.cases_to_choose}`,
      c?.duration_minutes && `${c.duration_minutes} min`,
    ].filter(Boolean).join(' · ')
  }
  const c = exam.config as LanguageConfig | null
  return [
    c?.language,
    c?.level,
    c?.skills?.length ? c.skills.map((s) => skillLabel(s)).join(', ') : null,
  ].filter(Boolean).join(' · ')
}

// ─── Formulario de registro ───────────────────────────────────────────────────

function PracticeForm({ exam, topics, initialDuration, onDone, onCancel }: {
  exam: Exam
  // Temario de la prueba
  topics: UserTopic[]
  initialDuration: number | null
  onDone: () => void
  onCancel: () => void
}) {
  const isCase = exam.type === 'caso_practico'
  const config = (isCase ? null : exam.config) as LanguageConfig | null
  const skills = config?.skills?.length
    ? LANGUAGE_SKILL_OPTIONS.filter((s) => config.skills.includes(s.value))
    : LANGUAGE_SKILL_OPTIONS
  const [title, setTitle] = useState('')
  const [duration, setDuration] = useState(initialDuration ? String(initialDuration) : '')
  const [score, setScore] = useState<number | null>(null)
  const [skill, setSkill] = useState<LanguageSkill | null>(isCase ? null : skills[0]?.value ?? null)
  const [notes, setNotes] = useState('')
  const [selected, setSelected] = useState<Set<number>>(new Set())
  // Nota de cada tema; si no se toca, la global
  const [topicScores, setTopicScores] = useState<Map<number, number>>(new Map())
  const create = useCreatePractice()

  const selectedTopics = topics.filter((t) => selected.has(Number(t.topic_id)))
  const missingScore = selectedTopics.some((t) => !topicScores.has(Number(t.topic_id)) && score === null)

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    create.mutate(
      {
        exam_id: exam.id,
        title: title.trim() || undefined,
        skill,
        duration_minutes: duration !== '' ? parseInt(duration, 10) : null,
        score,
        notes: notes.trim() || undefined,
        topics: selectedTopics.map((t) => ({
          topic_id: Number(t.topic_id),
          score: topicScores.get(Number(t.topic_id)) ?? (score as number),
        })),
      },
      { onSuccess: onDone },
    )
  }

  return (
    <form onSubmit={handleSubmit} className="bg-surface-container-lowest border border-primary/30 rounded-2xl p-5 space-y-5">
      <h2 className="font-headline font-bold text-on-surface">{isCase ? 'Registrar caso resuelto' : 'Registrar sesión de idioma'}</h2>

      {create.error && (
        <div className="text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">{create.error.message}</div>
      )}

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="sm:col-span-2">
          <label className={labelClass}>{isCase ? 'Caso' : 'Actividad'} <span className="font-normal">(opcional)</span></label>
          <input type="text" value={title} onChange={(e) => setTitle(e.target.value)} className={inputClass}
            placeholder={isCase ? 'Ej: Supuesto de contratación pública' : 'Ej: Listening de un podcast'} />
        </div>
        <div>
          <label className={labelClass}>Duración (min)</label>
          <input type="number" min="1" value={duration} onChange={(e) => setDuration(e.target.value)} className={inputClass} placeholder="60" />
        </div>
      </div>

      {!isCase && (
        <div>
          <p className={labelClass}>Destreza</p>
          <div className="flex flex-wrap gap-1.5">
            {skills.map((s) => (
              <button key={s.value} type="button" className={chipClass(skill === s.value)} onClick={() => setSkill(s.value)}>
                {s.label}
              </button>
            ))}
          </div>
        </div>
      )}

      <div>
        <p className={labelClass}>¿Qué tal te ha salido? <span className="font-normal">(0 = no lo resolví · 5 = perfecto)</span></p>
        <div className="flex flex-wrap gap-1.5">
          {SCORES.map((n) => (
            <button key={n} type="button" className={chipClass(score === n)} onClick={() => setScore(score === n ? null : n)}>{n}</button>
          ))}
        </div>
      </div>

      {topics.length > 0 && (
        <div className="space-y-3">
          <p className={labelClass}>
            Temas que has aplicado <span className="font-normal">(opcional: actualizan tu plan de repasos)</span>
          </p>
          <div className="max-h-64 overflow-y-auto rounded-xl border border-outline-variant/50 p-2">
            <TopicPicker topics={topics} selected={selected} onChange={setSelected} />
          </div>
          {selectedTopics.length > 0 && (
            <div className="space-y-1.5">
              {selectedTopics.map((t) => {
                const id = Number(t.topic_id)
                return (
                  <div key={id} className="flex items-center justify-between gap-3 text-sm">
                    <span className="truncate text-on-surface">Tema {t.topic_number}: {t.title}</span>
                    <select
                      value={topicScores.get(id) ?? score ?? ''}
                      onChange={(e) => setTopicScores((prev) => new Map(prev).set(id, Number(e.target.value)))}
                      className="shrink-0 px-2 py-1 text-sm bg-surface-container border border-outline-variant rounded-lg"
                    >
                      {score === null && !topicScores.has(id) && <option value="">Nota…</option>}
                      {SCORES.map((n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                  </div>
                )
              })}
            </div>
          )}
        </div>
      )}

      <div>
        <label className={labelClass}>Notas <span className="font-normal">(opcional)</span></label>
        <textarea value={notes} onChange={(e) => setNotes(e.target.value)} rows={2} className={inputClass}
          placeholder={isCase ? 'Qué te costó, qué repasar…' : 'Vocabulario nuevo, errores…'} />
      </div>

      <div className="flex gap-3">
        <button type="button" onClick={onCancel}
          className="flex-1 py-2.5 rounded-xl border border-outline-variant text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low transition-colors">
          Cancelar
        </button>
        <button type="submit" disabled={create.isPending || missingScore}
          title={missingScore ? 'Pon nota a los temas (o una nota global)' : undefined}
          className="flex-1 bg-primary text-on-primary font-semibold text-sm py-2.5 rounded-xl hover:bg-primary/90 active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed">
          {create.isPending ? 'Guardando…' : 'Guardar'}
        </button>
      </div>
    </form>
  )
}

// ─── Historial ────────────────────────────────────────────────────────────────

function SessionRow({ session }: { session: PracticeSession }) {
  const remove = useDeletePractice()
  const minutes = toNumber(session.duration_minutes)
  const score = toNumber(session.score)
  const date = new Date(session.practiced_at.replace(' ', 'T'))

  return (
    <div className="bg-surface-container-lowest rounded-xl px-4 py-3 flex items-start gap-3">
      <div className="w-10 text-center shrink-0">
        {score !== null
          ? <span className="text-xl font-black font-headline text-on-surface">{score}<span className="text-xs text-on-surface-variant">/5</span></span>
          : <span className="material-symbols-outlined text-on-surface-variant">{session.kind === 'idiomas' ? 'translate' : 'cases'}</span>}
      </div>
      <div className="flex-1 min-w-0">
        <p className="text-sm font-semibold text-on-surface truncate">
          {session.title ?? (session.kind === 'idiomas' ? skillLabel(session.skill) ?? 'Sesión de idioma' : 'Caso práctico')}
        </p>
        <p className="text-xs text-on-surface-variant">
          {date.toLocaleDateString('es-ES', { day: 'numeric', month: 'short' })}
          {minutes ? ` · ${formatMinutes(minutes)}` : ''}
          {session.title && session.skill ? ` · ${skillLabel(session.skill)}` : ''}
        </p>
        {session.topics.length > 0 && (
          <p className="text-[11px] text-on-surface-variant mt-1">
            {session.topics.map((t) => `T${t.topic_number} (${t.score})`).join(' · ')}
          </p>
        )}
        {session.notes && <p className="text-xs text-on-surface-variant mt-1 italic">{session.notes}</p>}
      </div>
      <button type="button" title="Eliminar del historial" disabled={remove.isPending}
        onClick={() => { if (window.confirm('¿Eliminar del historial? Los ajustes en tu plan de repasos se mantienen.')) remove.mutate(Number(session.id)) }}
        className="p-1.5 rounded-lg text-on-surface-variant hover:bg-error/10 hover:text-error shrink-0">
        <span className="material-symbols-outlined text-lg">delete</span>
      </button>
    </div>
  )
}

function StatTile({ value, label }: { value: string; label: string }) {
  return (
    <div className="bg-surface-container-lowest rounded-xl p-4 text-center">
      <p className="text-2xl font-black font-headline text-on-surface">{value}</p>
      <p className="text-xs text-on-surface-variant">{label}</p>
    </div>
  )
}

// ─── Página principal ─────────────────────────────────────────────────────────

type View =
  | { state: 'list' }
  | { state: 'timer'; endsAt: number; startedAt: number }
  | { state: 'form'; duration: number | null }

export function Practice() {
  const { data: examsData, isLoading } = useExams()
  const { data: topicsData } = useTopics()
  const [examId, setExamId] = useState<number | null>(null)
  const [view, setView] = useState<View>({ state: 'list' })

  const exams = useMemo(
    () => (examsData?.exams ?? []).filter((e) => e.type === 'caso_practico' || e.type === 'idiomas'),
    [examsData],
  )
  const exam = exams.find((e) => e.id === examId) ?? exams[0] ?? null
  const { data: practice } = usePractice(exam?.id ?? null)
  const topics = useMemo(
    () => exam ? (topicsData?.topics ?? []).filter((t) => exam.effective_topic_ids.includes(Number(t.topic_id))) : [],
    [topicsData, exam],
  )

  const caseDuration = exam?.type === 'caso_practico' ? (exam.config as CasePracticeConfig | null)?.duration_minutes ?? null : null
  const finishTimer = useCallback(() => {
    setView((v) => v.state === 'timer'
      ? { state: 'form', duration: Math.max(1, Math.round((Date.now() - v.startedAt) / 60_000)) }
      : v)
  }, [])

  if (isLoading) {
    return <div className="max-w-2xl mx-auto px-6 py-8 text-sm text-outline">Cargando...</div>
  }

  if (!exam) {
    return (
      <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8">
        <h1 className="text-3xl font-extrabold font-headline text-on-surface tracking-tight mb-2">Práctica</h1>
        <p className="text-sm text-on-surface-variant">Añade una prueba de caso práctico o de idioma en Mi proceso para registrar aquí tu práctica.</p>
      </div>
    )
  }

  const isCase = exam.type === 'caso_practico'
  const stats = practice?.stats
  const bySkill = stats && !Array.isArray(stats.minutes_by_skill) ? stats.minutes_by_skill : {}

  if (view.state === 'timer') {
    return (
      <div className="max-w-2xl mx-auto px-4 sm:px-6 py-16 flex flex-col items-center text-center gap-6">
        <p className="text-sm font-semibold text-on-surface-variant uppercase tracking-widest">{exam.name}</p>
        <Countdown endsAt={view.endsAt} onFinish={finishTimer} />
        <p className="text-sm text-on-surface-variant max-w-sm">Resuelve el caso como en el examen. Al terminar, registra cómo te ha ido y qué temas has aplicado.</p>
        <button type="button" onClick={finishTimer}
          className="signature-gradient text-on-primary font-bold px-6 py-3 rounded-xl">
          He terminado
        </button>
      </div>
    )
  }

  return (
    <div className="max-w-2xl mx-auto px-4 sm:px-6 py-8">
      <div className="flex items-start justify-between gap-4 mb-6">
        <div>
          <h1 className="text-3xl font-extrabold font-headline text-on-surface tracking-tight">Práctica</h1>
          <p className="text-sm text-on-surface-variant mt-1">
            {typeLabel(exam.type)}{configSummary(exam) ? ` · ${configSummary(exam)}` : ''}
          </p>
        </div>
        {view.state === 'list' && (
          <div className="flex gap-2 shrink-0">
            {isCase && caseDuration && (
              <button type="button"
                onClick={() => setView({ state: 'timer', startedAt: Date.now(), endsAt: Date.now() + caseDuration * 60_000 })}
                className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container-high text-on-surface hover:bg-surface-container-highest flex items-center gap-1.5">
                <span className="material-symbols-outlined text-base">timer</span>
                Simulacro
              </button>
            )}
            <button type="button" onClick={() => setView({ state: 'form', duration: null })}
              className="signature-gradient text-on-primary font-bold px-4 py-2.5 rounded-xl flex items-center gap-1.5 text-sm">
              <span className="material-symbols-outlined text-base">add</span>
              Registrar
            </button>
          </div>
        )}
      </div>

      <ExamSelector exams={exams} value={exam.id} onChange={(id) => { setExamId(id); setView({ state: 'list' }) }} className="mb-6" />

      {view.state === 'form' && (
        <div className="mb-6">
          <PracticeForm
            key={exam.id}
            exam={exam}
            topics={topics}
            initialDuration={view.duration}
            onDone={() => setView({ state: 'list' })}
            onCancel={() => setView({ state: 'list' })}
          />
        </div>
      )}

      {stats && (
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
          <StatTile value={String(stats.count)} label={isCase ? 'casos resueltos' : 'sesiones'} />
          <StatTile value={formatMinutes(stats.minutes)} label="en total" />
          <StatTile value={formatMinutes(stats.minutes_week)} label="últimos 7 días" />
          <StatTile value={stats.avg_score !== null ? `${stats.avg_score}/5` : '—'} label="nota media" />
        </div>
      )}

      {!isCase && Object.keys(bySkill).length > 0 && (
        <div className="flex flex-wrap gap-2 mb-6">
          {LANGUAGE_SKILL_OPTIONS.filter((s) => bySkill[s.value]).map((s) => (
            <span key={s.value} className="px-3 py-1.5 rounded-full bg-secondary-container text-on-secondary-container text-xs font-semibold">
              {s.label}: {formatMinutes(bySkill[s.value] as number)}
            </span>
          ))}
        </div>
      )}

      {practice && practice.sessions.length === 0 ? (
        <div className="flex flex-col items-center py-16 text-center">
          <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">{isCase ? 'cases' : 'translate'}</span>
          <p className="text-lg font-bold text-on-surface">Aún no has registrado práctica</p>
          <p className="text-sm text-on-surface-variant mt-1">
            {isCase ? 'Resuelve un caso y registra cómo te ha ido.' : 'Registra tus sesiones de idioma para ver cuánto practicas cada destreza.'}
          </p>
        </div>
      ) : (
        <div className="space-y-2">
          {practice?.sessions.map((s) => <SessionRow key={s.id} session={s} />)}
        </div>
      )}
    </div>
  )
}
