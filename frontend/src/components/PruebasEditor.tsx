import { useState, useMemo } from 'react'
import { useCreateExam, useUpdateExam, useDeleteExam, useReorderExams } from '../hooks/useExams'
import { ExamFormatFields } from './ExamFormatFields'
import {
  LANGUAGE_LEVELS, LANGUAGE_SKILL_OPTIONS, STATUS_OPTIONS,
  blocksFromTopics, daysUntil, examFormatPayload, examFormatValueFrom, hasDevelopment, toNumber, typeIcon, typeLabel,
} from '../utils/examFormat'
import type { ExamFormatValue } from '../utils/examFormat'
import type { CreateExamPayload } from '../services/exams'
import type {
  CasePracticeConfig, Exam, ExamInclude, ExamStatus, LanguageConfig, LanguageSkill, UserTopic,
} from '../types'

// Editor de las pruebas del proceso activo: lista ordenable, alta, edición y borrado.
// Se usa en Mi proceso y en el onboarding.

// ─── Formulario de prueba ─────────────────────────────────────────────────────

// Temario incluido de cada otra prueba: 'all' = entera, array = solo esos bloques
type IncludesDraft = Record<number, 'all' | number[]>

interface PruebaDraft {
  name: string
  exam_date: string
  is_eliminatory: boolean
  format: ExamFormatValue
  topics_per_draw: string
  topics_to_develop: string
  cases_count: string
  cases_to_choose: string
  case_duration: string
  language: string
  level: string
  skills: LanguageSkill[]
  language_duration: string
  includes: IncludesDraft
  status: ExamStatus
  result_score: string
}

const str = (v: number | string | null | undefined) => toNumber(v)?.toString() ?? ''

function draftFrom(exam: Exam | null): PruebaDraft {
  const cases = (exam?.type === 'caso_practico' ? exam.config : null) as CasePracticeConfig | null
  const lang = (exam?.type === 'idiomas' ? exam.config : null) as LanguageConfig | null
  const includes: IncludesDraft = {}
  exam?.includes.forEach((inc) => {
    if (inc.category_id === null) {
      includes[inc.exam_id] = 'all'
    } else if (includes[inc.exam_id] !== 'all') {
      includes[inc.exam_id] = [...((includes[inc.exam_id] as number[] | undefined) ?? []), inc.category_id]
    }
  })
  return {
    name: exam?.name ?? '',
    exam_date: exam?.exam_date ?? '',
    is_eliminatory: exam?.is_eliminatory ?? false,
    format: examFormatValueFrom(exam),
    topics_per_draw: str(exam?.topics_per_draw),
    topics_to_develop: str(exam?.topics_to_develop),
    cases_count: str(cases?.cases_count),
    cases_to_choose: str(cases?.cases_to_choose),
    case_duration: str(cases?.duration_minutes),
    language: lang?.language ?? '',
    level: lang?.level ?? '',
    skills: lang?.skills ?? [],
    language_duration: str(lang?.duration_minutes),
    includes,
    status: exam?.status ?? 'pending',
    result_score: str(exam?.result_score),
  }
}

function payloadFrom(d: PruebaDraft): CreateExamPayload {
  const int = (v: string) => (v !== '' ? parseInt(v, 10) : null)
  const type = d.format.type
  const includes: ExamInclude[] = Object.entries(d.includes).flatMap(([id, value]): ExamInclude[] =>
    value === 'all'
      ? [{ exam_id: Number(id), category_id: null }]
      : value.map((categoryId) => ({ exam_id: Number(id), category_id: categoryId })),
  )
  return {
    name: d.name.trim() || undefined,
    exam_date: d.exam_date || null,
    is_eliminatory: d.is_eliminatory,
    ...examFormatPayload(d.format),
    topics_per_draw: hasDevelopment(type) ? int(d.topics_per_draw) : null,
    topics_to_develop: hasDevelopment(type) ? int(d.topics_to_develop) : null,
    config: type === 'caso_practico'
      ? { cases_count: int(d.cases_count), cases_to_choose: int(d.cases_to_choose), duration_minutes: int(d.case_duration) }
      : type === 'idiomas'
        ? { language: d.language.trim(), level: d.level || null, skills: d.skills, duration_minutes: int(d.language_duration) }
        : null,
    includes,
    status: d.status,
    result_score: d.result_score !== '' ? Number(d.result_score.replace(',', '.')) : null,
  }
}

export const inputClass = 'w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors'
export const labelClass = 'block text-xs font-semibold text-on-surface-variant mb-1.5'

function chipClass(active: boolean) {
  return `px-3 py-1.5 rounded-lg text-xs font-semibold transition-all active:scale-[0.97] ${
    active ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
  }`
}

function NumberField({ label, value, onChange, placeholder }: {
  label: string
  value: string
  onChange: (v: string) => void
  placeholder?: string
}) {
  return (
    <div>
      <label className={labelClass}>{label}</label>
      <input type="number" min="1" value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} className={inputClass} />
    </div>
  )
}

// Qué temario toma esta prueba de las demás: nada, la prueba entera o algunos bloques
function IncludesEditor({ others, topics, value, onChange }: {
  others: Exam[]
  topics: UserTopic[]
  value: IncludesDraft
  onChange: (v: IncludesDraft) => void
}) {
  if (others.length === 0) return null

  function setFor(examId: number, next: 'all' | number[] | null) {
    const copy = { ...value }
    if (next === null || (Array.isArray(next) && next.length === 0)) delete copy[examId]
    else copy[examId] = next
    onChange(copy)
  }

  return (
    <div className="space-y-3">
      <p className={labelClass}>¿Incluye temario de otras pruebas?</p>
      {others.map((other) => {
        const current = value[other.id]
        const blocks = blocksFromTopics(topics.filter((t) => other.effective_topic_ids.includes(Number(t.topic_id))))
        const mode = current === undefined ? 'none' : current === 'all' ? 'all' : 'blocks'
        return (
          <div key={other.id} className="rounded-xl border border-outline-variant/50 p-3 space-y-2">
            <p className="text-sm font-semibold text-on-surface">{other.position}. {other.name}</p>
            <div className="flex flex-wrap gap-1.5">
              <button type="button" className={chipClass(mode === 'none')} onClick={() => setFor(other.id, null)}>No</button>
              <button type="button" className={chipClass(mode === 'all')} onClick={() => setFor(other.id, 'all')}>Todo su temario</button>
              {blocks.length > 0 && (
                <button type="button" className={chipClass(mode === 'blocks')} onClick={() => setFor(other.id, [blocks[0].id])}>
                  Algunos bloques
                </button>
              )}
            </div>
            {mode === 'blocks' && (
              <div className="flex flex-wrap gap-1.5 pt-1">
                {blocks.map((b) => {
                  const selected = (current as number[]).includes(b.id)
                  return (
                    <button
                      key={b.id}
                      type="button"
                      onClick={() => setFor(other.id, selected
                        ? (current as number[]).filter((id) => id !== b.id)
                        : [...(current as number[]), b.id])}
                      className={`px-2.5 py-1 rounded-full text-[11px] font-semibold transition-all ${
                        selected ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-container text-on-surface-variant'
                      }`}
                    >
                      {b.name}
                    </button>
                  )
                })}
              </div>
            )}
          </div>
        )
      })}
    </div>
  )
}

function PruebaForm({ exam, others, topics, showResult, onSubmit, onCancel }: {
  exam: Exam | null
  showResult: boolean
  others: Exam[]
  topics: UserTopic[]
  onSubmit: (payload: CreateExamPayload) => Promise<void>
  onCancel: () => void
}) {
  const [draft, setDraft] = useState<PruebaDraft>(() => draftFrom(exam))
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const set = <K extends keyof PruebaDraft>(key: K, v: PruebaDraft[K]) => setDraft((d) => ({ ...d, [key]: v }))
  const type = draft.format.type
  // El reparto del test se hace con los bloques del temario de esta prueba
  const blocks = useMemo(
    () => blocksFromTopics(exam ? topics.filter((t) => exam.effective_topic_ids.includes(Number(t.topic_id))) : topics),
    [exam, topics],
  )

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setSaving(true)
    setError('')
    try {
      await onSubmit(payloadFrom(draft))
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo guardar. Inténtalo de nuevo.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      {error && (
        <div className="flex items-center gap-2 text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">
          <span className="material-symbols-outlined text-base shrink-0">error</span>
          {error}
        </div>
      )}

      <div>
        <label className={labelClass}>Nombre de la prueba</label>
        <input
          type="text"
          value={draft.name}
          onChange={(e) => set('name', e.target.value)}
          placeholder={`Ej: Primer ejercicio (por defecto: ${typeLabel(type)})`}
          className={inputClass}
        />
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
        <div>
          <label className={labelClass}>Fecha <span className="font-normal">(opcional)</span></label>
          <input type="date" value={draft.exam_date} onChange={(e) => set('exam_date', e.target.value)} className={inputClass} />
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={draft.is_eliminatory}
          onClick={() => set('is_eliminatory', !draft.is_eliminatory)}
          className="flex items-center gap-3 py-2.5 text-left"
        >
          <span className={`relative shrink-0 w-12 h-7 rounded-full transition-colors ${draft.is_eliminatory ? 'bg-primary' : 'bg-surface-container-highest'}`}>
            <span className={`absolute top-1 left-1 w-5 h-5 rounded-full bg-surface-container-lowest shadow transition-transform ${draft.is_eliminatory ? 'translate-x-5' : ''}`} />
          </span>
          <span className="text-sm font-semibold text-on-surface">Eliminatoria</span>
        </button>
      </div>

      <ExamFormatFields value={draft.format} onChange={(f) => set('format', f)} blocks={blocks} />

      {hasDevelopment(type) && (
        <div className="grid grid-cols-2 gap-4">
          <NumberField label="Temas en el sorteo" value={draft.topics_per_draw} onChange={(v) => set('topics_per_draw', v)} placeholder="3" />
          <NumberField label="Temas a desarrollar" value={draft.topics_to_develop} onChange={(v) => set('topics_to_develop', v)} placeholder="1" />
        </div>
      )}

      {type === 'caso_practico' && (
        <div className="grid grid-cols-3 gap-3 rounded-xl bg-surface-container-low/60 p-4">
          <NumberField label="Casos propuestos" value={draft.cases_count} onChange={(v) => set('cases_count', v)} placeholder="3" />
          <NumberField label="A resolver" value={draft.cases_to_choose} onChange={(v) => set('cases_to_choose', v)} placeholder="2" />
          <NumberField label="Duración (min)" value={draft.case_duration} onChange={(v) => set('case_duration', v)} placeholder="120" />
        </div>
      )}

      {type === 'idiomas' && (
        <div className="space-y-4 rounded-xl bg-surface-container-low/60 p-4">
          <div className="grid grid-cols-2 gap-4">
            <div>
              <label className={labelClass}>Idioma</label>
              <input type="text" value={draft.language} onChange={(e) => set('language', e.target.value)} placeholder="Inglés" className={inputClass} />
            </div>
            <NumberField label="Duración (min)" value={draft.language_duration} onChange={(v) => set('language_duration', v)} placeholder="90" />
          </div>
          <div>
            <p className={labelClass}>Nivel</p>
            <div className="flex flex-wrap gap-1.5">
              {LANGUAGE_LEVELS.map((level) => (
                <button key={level} type="button" className={chipClass(draft.level === level)}
                  onClick={() => set('level', draft.level === level ? '' : level)}>
                  {level}
                </button>
              ))}
            </div>
          </div>
          <div>
            <p className={labelClass}>Qué se evalúa</p>
            <div className="flex flex-wrap gap-1.5">
              {LANGUAGE_SKILL_OPTIONS.map((skill) => {
                const active = draft.skills.includes(skill.value)
                return (
                  <button key={skill.value} type="button" className={chipClass(active)}
                    onClick={() => set('skills', active ? draft.skills.filter((s) => s !== skill.value) : [...draft.skills, skill.value])}>
                    {skill.label}
                  </button>
                )
              })}
            </div>
          </div>
        </div>
      )}

      <IncludesEditor others={others} topics={topics} value={draft.includes} onChange={(v) => set('includes', v)} />

      {exam && showResult && (
        <div className="space-y-2 pt-4 border-t border-outline-variant/30">
          <p className={labelClass}>Resultado</p>
          <div className="flex flex-wrap gap-1.5">
            {STATUS_OPTIONS.map((opt) => (
              <button key={opt.value} type="button" className={chipClass(draft.status === opt.value)} onClick={() => set('status', opt.value)}>
                {opt.label}
              </button>
            ))}
          </div>
          {draft.status !== 'pending' && (
            <div className="max-w-[10rem]">
              <label className={labelClass}>Nota <span className="font-normal">(opcional)</span></label>
              <input type="text" inputMode="decimal" value={draft.result_score} onChange={(e) => set('result_score', e.target.value)} placeholder="7,5" className={inputClass} />
            </div>
          )}
        </div>
      )}

      <div className="flex gap-3 pt-2">
        <button type="button" onClick={onCancel}
          className="flex-1 py-2.5 rounded-xl border border-outline-variant text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low transition-colors">
          Cancelar
        </button>
        <button type="submit" disabled={saving}
          className="flex-1 bg-primary text-on-primary font-semibold text-sm py-2.5 rounded-xl hover:bg-primary/90 active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed">
          {saving ? 'Guardando…' : exam ? 'Guardar cambios' : 'Añadir prueba'}
        </button>
      </div>
    </form>
  )
}

// ─── Tarjeta de prueba ────────────────────────────────────────────────────────

function temarioSummary(exam: Exam, exams: Exam[]): string {
  const parts: string[] = []
  if (exam.own_topic_count > 0) parts.push(`${exam.own_topic_count} temas propios`)
  const included = [...new Set(exam.includes.map((i) => i.exam_id))]
    .map((id) => exams.find((e) => e.id === id))
    .filter((e): e is Exam => e !== undefined)
    .map((e) => {
      const partial = exam.includes.some((i) => i.exam_id === e.id && i.category_id !== null)
      return `${partial ? 'parte de' : 'todo'} «${e.name}»`
    })
  if (included.length > 0) parts.push(`incluye ${included.join(' y ')}`)
  if (parts.length === 0) return 'Sin temario'
  return `${parts.join(', ')} · ${exam.effective_topic_ids.length} temas en total`
}

function PruebaCard({ exam, exams, topics, showResult, isFirst, isLast, onMove }: {
  exam: Exam
  showResult: boolean
  exams: Exam[]
  topics: UserTopic[]
  isFirst: boolean
  isLast: boolean
  onMove: (direction: -1 | 1) => void
}) {
  const [editing, setEditing] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const others = exams.filter((e) => e.id !== exam.id)
  const [moveTo, setMoveTo] = useState<number>(others[0]?.id ?? 0)
  const update = useUpdateExam()
  const remove = useDeleteExam()
  const status = STATUS_OPTIONS.find((s) => s.value === exam.status)
  const days = exam.exam_date ? daysUntil(exam.exam_date) : null

  if (editing) {
    return (
      <div className="bg-surface-container-lowest border border-primary/30 rounded-2xl p-5">
        <h3 className="font-headline font-bold text-on-surface mb-4">Editar prueba {exam.position}</h3>
        <PruebaForm
          exam={exam}
          others={others}
          topics={topics}
          showResult={showResult}
          onSubmit={async (payload) => {
            await update.mutateAsync({ id: exam.id, payload })
            setEditing(false)
          }}
          onCancel={() => setEditing(false)}
        />
      </div>
    )
  }

  return (
    <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-4">
      <div className="flex items-start gap-3">
        <div className="w-10 h-10 rounded-full bg-secondary-container text-on-secondary-container flex items-center justify-center shrink-0">
          <span className="material-symbols-outlined text-xl">{typeIcon(exam.type)}</span>
        </div>
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-2 flex-wrap">
            <p className="font-semibold text-on-surface">{exam.position}. {exam.name}</p>
            {exam.is_eliminatory && (
              <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-error-container text-on-error-container">Eliminatoria</span>
            )}
            {status && exam.status !== 'pending' && (
              <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${status.cls}`}>
                {status.label}{toNumber(exam.result_score) !== null ? ` · ${toNumber(exam.result_score)}` : ''}
              </span>
            )}
          </div>
          <p className="text-xs text-on-surface-variant mt-0.5">
            {typeLabel(exam.type)}
            {' · '}
            {exam.exam_date
              ? `${new Date(`${exam.exam_date}T00:00:00`).toLocaleDateString('es-ES', { day: 'numeric', month: 'long', year: 'numeric' })}${
                days !== null && days >= 0 && exam.status === 'pending' ? ` (faltan ${days} días)` : ''}`
              : 'Sin fecha'}
          </p>
          <p className="text-xs text-on-surface-variant mt-0.5">{temarioSummary(exam, exams)}</p>
        </div>
        <div className="flex items-center gap-0.5 shrink-0">
          <button type="button" disabled={isFirst} onClick={() => onMove(-1)} title="Subir"
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container disabled:opacity-30">
            <span className="material-symbols-outlined text-lg">arrow_upward</span>
          </button>
          <button type="button" disabled={isLast} onClick={() => onMove(1)} title="Bajar"
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container disabled:opacity-30">
            <span className="material-symbols-outlined text-lg">arrow_downward</span>
          </button>
          <button type="button" onClick={() => setEditing(true)} title="Editar"
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container">
            <span className="material-symbols-outlined text-lg">edit</span>
          </button>
          <button type="button" disabled={others.length === 0} onClick={() => setConfirmDelete(true)}
            title={others.length === 0 ? 'Tu proceso necesita al menos una prueba' : 'Eliminar'}
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-error/10 hover:text-error disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-on-surface-variant">
            <span className="material-symbols-outlined text-lg">delete</span>
          </button>
        </div>
      </div>

      {confirmDelete && (
        <div className="mt-4 rounded-xl bg-error/5 border border-error/20 p-4 space-y-3">
          <p className="text-sm text-on-surface">¿Eliminar «{exam.name}»?</p>
          {exam.own_topic_count > 0 && (
            <div>
              <label className={labelClass}>Sus {exam.own_topic_count} temas pasarán a:</label>
              <select value={moveTo} onChange={(e) => setMoveTo(Number(e.target.value))} className={inputClass}>
                {others.map((o) => <option key={o.id} value={o.id}>{o.position}. {o.name}</option>)}
              </select>
            </div>
          )}
          <div className="flex gap-2">
            <button type="button" onClick={() => setConfirmDelete(false)}
              className="px-4 py-2 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container">
              Cancelar
            </button>
            <button type="button" disabled={remove.isPending}
              onClick={() => remove.mutate({ id: exam.id, moveTopicsTo: moveTo }, { onSuccess: () => setConfirmDelete(false) })}
              className="px-4 py-2 rounded-xl text-sm font-semibold bg-error text-on-error disabled:opacity-50">
              {remove.isPending ? 'Eliminando…' : 'Eliminar'}
            </button>
          </div>
        </div>
      )}
    </div>
  )
}

// ─── Lista de pruebas ─────────────────────────────────────────────────────────

export function PruebasList({ exams, topics, showResult = true, emptyText }: {
  exams: Exam[]
  topics: UserTopic[]
  // El resultado de la prueba no tiene sentido durante el alta
  showResult?: boolean
  emptyText?: string
}) {
  const createExam = useCreateExam()
  const reorder = useReorderExams()
  const [adding, setAdding] = useState(false)

  function move(index: number, direction: -1 | 1) {
    const ids = exams.map((e) => e.id)
    const target = index + direction
    ;[ids[index], ids[target]] = [ids[target], ids[index]]
    reorder.mutate(ids)
  }

  return (
    <div>
      <div className="flex items-center justify-between mb-3">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide">Pruebas</h2>
        {!adding && (
          <button type="button" onClick={() => setAdding(true)}
            className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline underline-offset-4">
            <span className="material-symbols-outlined text-base">add</span>
            Añadir prueba
          </button>
        )}
      </div>

      <div className="space-y-3">
        {exams.length === 0 && !adding && (
          <p className="text-sm text-on-surface-variant bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5">
            {emptyText ?? 'Aún no has añadido ninguna prueba. Tu proceso necesita al menos una.'}
          </p>
        )}

        {exams.map((exam, i) => (
          <PruebaCard
            key={exam.id}
            exam={exam}
            exams={exams}
            topics={topics}
            showResult={showResult}
            isFirst={i === 0}
            isLast={i === exams.length - 1}
            onMove={(direction) => move(i, direction)}
          />
        ))}

        {adding && (
          <div className="bg-surface-container-lowest border border-primary/30 rounded-2xl p-5">
            <h3 className="font-headline font-bold text-on-surface mb-4">Nueva prueba</h3>
            <PruebaForm
              exam={null}
              others={exams}
              topics={topics}
              showResult={false}
              onSubmit={async (payload) => {
                await createExam.mutateAsync(payload)
                setAdding(false)
              }}
              onCancel={() => setAdding(false)}
            />
          </div>
        )}
      </div>
    </div>
  )
}
