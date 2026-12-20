import { ForgettingCurve } from '../components/ForgettingCurve'
import React, { useState, useMemo, useRef, useEffect } from 'react'
import { useTopics, useUpdateTopic, useDeleteTopic, useDeleteTopicsBatch, useDeleteAllTopics, useCreateTopic } from '../hooks/useTopics'
import { BlockSelect } from '../components/BlockSelect'
import { ExamSelector } from '../components/ExamSelector'
import { useExams } from '../hooks/useExams'
import type { Exam, NoteSummary, TopicImportance, UserTopic } from '../types'
import { useNotesSummary } from '../hooks/useNotes'
import { navigate } from '../navigation'
import { IMPORTANCE_NOTE, IMPORTANCE_OPTIONS, importanceOf, importanceRank } from '../utils/importance'

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatRelative(dateStr: string | null): string {
  if (!dateStr) return 'Pendiente'
  const date = new Date(dateStr)
  const now = new Date()
  now.setHours(0, 0, 0, 0)
  const d = new Date(date)
  d.setHours(0, 0, 0, 0)
  const diff = Math.round((d.getTime() - now.getTime()) / 86_400_000)
  if (diff === 0)  return 'Hoy'
  if (diff === 1)  return 'Mañana'
  if (diff === -1) return 'Ayer'
  if (diff > 0 && diff < 30)  return `En ${diff} días`
  if (diff < 0 && diff > -30) return `Hace ${Math.abs(diff)} días`
  return new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' }).format(date)
}

function isDue(dateStr: string | null): boolean {
  if (!dateStr) return false
  return dateStr.slice(0, 10) <= new Date().toISOString().slice(0, 10)
}

// Días de intervalo SM-2 a partir de los cuales un tema se considera dominado (igual que el backend).
const MASTERY_INTERVAL_DAYS = 21

// Nivel de dominio según el intervalo actual del SM-2: crece con cada repaso aprobado y se
// reinicia al suspender. No se usa el factor de facilidad porque con aciertos del 60–75 %
// (nota 6/10) baja, y la barra retrocedía aunque el opositor fuera aprobando.
// Mismo criterio que la consolidación del Dashboard.
function masteryPercent(topic: UserTopic): number {
  if (topic.status === 'not_started' || topic.study_count === 0) return 0
  if (topic.status === 'mastered') return 100
  return Math.round(Math.min(topic.interval_days / MASTERY_INTERVAL_DAYS, 0.9) * 100)
}

// ─── Ordenación ───────────────────────────────────────────────────────────────

type SortKey = 'number' | 'importance' | 'status' | 'last_studied' | 'next_review' | 'mastery'

const STATUS_ORDER: Record<UserTopic['status'], number> = {
  not_started: 0, in_progress: 1, mastered: 2,
}

function sortTopics(topics: UserTopic[], key: SortKey): UserTopic[] {
  return [...topics].sort((a, b) => {
    switch (key) {
      case 'number':  return a.topic_number - b.topic_number
      case 'importance': return importanceRank(b) - importanceRank(a) || (importanceOf(a) === null ? 1 : 0) - (importanceOf(b) === null ? 1 : 0) || a.topic_number - b.topic_number
      case 'status':  return STATUS_ORDER[a.status] - STATUS_ORDER[b.status] || a.topic_number - b.topic_number
      case 'mastery': return masteryPercent(a) - masteryPercent(b) || a.topic_number - b.topic_number
      case 'last_studied':
        if (!a.last_studied_at && !b.last_studied_at) return a.topic_number - b.topic_number
        if (!a.last_studied_at) return -1
        if (!b.last_studied_at) return 1
        return new Date(a.last_studied_at).getTime() - new Date(b.last_studied_at).getTime()
      case 'next_review':
        if (!a.next_review_at && !b.next_review_at) return a.topic_number - b.topic_number
        if (!a.next_review_at) return -1
        if (!b.next_review_at) return 1
        return new Date(a.next_review_at).getTime() - new Date(b.next_review_at).getTime()
      default: return 0
    }
  })
}

// ─── Acento lateral por estado ────────────────────────────────────────────────

function accentColor(topic: UserTopic): string {
  if (isDue(topic.next_review_at) && topic.status !== 'not_started') return 'bg-error'
  if (topic.status === 'mastered')    return 'bg-primary'
  if (topic.status === 'in_progress') return 'bg-primary-container'
  return 'bg-surface-container-highest'
}

const STATUS_BADGE: Record<UserTopic['status'], { label: string; cls: string }> = {
  not_started: { label: 'Sin empezar', cls: 'bg-surface-container-high text-on-surface-variant' },
  in_progress: { label: 'En progreso', cls: 'bg-primary-fixed text-on-primary-fixed-variant' },
  mastered:    { label: 'Dominado',    cls: 'bg-secondary-container text-on-secondary-container' },
}

// ─── Importancia ──────────────────────────────────────────────────────────────

function ImportanceBadge({ topic }: { topic: UserTopic }) {
  const opt = IMPORTANCE_OPTIONS.find((o) => o.value === importanceOf(topic))
  if (!opt) return null
  return (
    <span
      title={`Importancia ${opt.label.toLowerCase()}`}
      className={`inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 ${opt.cls}`}
    >
      <span className="material-symbols-outlined text-[12px]">{opt.icon}</span>
      {opt.label}
    </span>
  )
}

function ImportancePicker({ value, onChange, disabled, size = 'md' }: {
  value: TopicImportance | null
  onChange: (value: TopicImportance | null) => void
  disabled?: boolean
  size?: 'sm' | 'md'
}) {
  const pad = size === 'sm' ? 'px-2 py-1 text-[11px]' : 'px-3 py-1.5 text-xs'
  const options: { value: TopicImportance | null; label: string; icon?: string; cls: string }[] = [
    { value: null, label: 'Sin indicar', cls: 'bg-primary text-on-primary' },
    ...IMPORTANCE_OPTIONS,
  ]
  return (
    <div className="flex items-center gap-1 flex-wrap">
      {options.map((opt) => {
        const active = value === opt.value
        return (
          <button
            key={opt.value ?? 'none'}
            type="button"
            disabled={disabled}
            onClick={(e) => { e.stopPropagation(); onChange(opt.value) }}
            className={`inline-flex items-center gap-1 rounded-full font-semibold transition-all active:scale-[0.97] disabled:opacity-50 ${pad} ${
              active
                ? `${opt.cls} ring-2 ring-primary/30`
                : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
            }`}
          >
            {opt.icon && <span className="material-symbols-outlined text-[13px]">{opt.icon}</span>}
            {opt.label}
          </button>
        )
      })}
    </div>
  )
}

function ImportanceNote({ className = '' }: { className?: string }) {
  return (
    <p className={`flex items-start gap-1.5 text-[11px] leading-snug text-on-surface-variant ${className}`}>
      <span className="material-symbols-outlined text-[14px] text-primary shrink-0">info</span>
      {IMPORTANCE_NOTE}
    </p>
  )
}

// ─── Barra de dominio ─────────────────────────────────────────────────────────

function MasteryBar({ topic, size = 'md' }: { topic: UserTopic; size?: 'sm' | 'md' }) {
  const pct = masteryPercent(topic)
  const barColor = topic.status === 'mastered'
    ? 'bg-primary'
    : topic.status === 'in_progress'
      ? 'bg-primary-container'
      : 'bg-outline/30'

  if (size === 'sm') {
    return (
      <div className="w-28">
        <div className="flex justify-between items-center mb-1">
          <span className="text-[10px] font-bold text-on-surface-variant">{pct}%</span>
        </div>
        <div className="h-1.5 w-full bg-surface-container-highest rounded-full overflow-hidden">
          <div className={`h-full rounded-full transition-all duration-500 ${barColor}`} style={{ width: `${pct}%` }} />
        </div>
      </div>
    )
  }

  return (
    <div className="w-full">
      <div className="flex justify-between items-center mb-1.5">
        <span className="text-xs font-bold text-on-surface">{pct}%</span>
        <span className="text-xs text-on-surface-variant">{topic.study_count} {topic.study_count === 1 ? 'repaso' : 'repasos'}</span>
      </div>
      <div className="h-2 w-full bg-surface-container-highest rounded-full overflow-hidden">
        <div className={`h-full rounded-full transition-all duration-700 ${barColor}`} style={{ width: `${pct}%` }} />
      </div>
    </div>
  )
}

// ─── Stat mini en acordeón ────────────────────────────────────────────────────

function Stat({ label, value, highlight }: { label: string; value: string | number; highlight?: boolean }) {
  return (
    <div>
      <p className="text-xs text-on-surface-variant mb-1">{label}</p>
      <p className={`text-sm font-bold ${highlight ? 'text-error' : 'text-on-surface'}`}>{value}</p>
    </div>
  )
}

// ─── Fila de la tabla con acordeón ───────────────────────────────────────────

function TopicRow({ topic, note, expanded, onToggle }: {
  topic: UserTopic
  // Resumen de los apuntes del tema (undefined = aún no tiene)
  note?: NoteSummary
  expanded: boolean
  onToggle: () => void
}) {
  const overdue = isDue(topic.next_review_at) && topic.status !== 'not_started'
  const badge   = STATUS_BADGE[topic.status]
  const updateMutation = useUpdateTopic()

  return (
    <tbody>
      <tr
        className="group hover:bg-surface-container-low/40 transition-colors cursor-pointer"
        onClick={onToggle}
      >
        <td className="px-6 py-5">
          <div className="flex items-center gap-4">
            <div className={`w-1 h-10 rounded-full shrink-0 ${accentColor(topic)}`} />
            <div className="min-w-0">
              <div className="flex items-center gap-2 min-w-0">
                <p className="font-headline font-bold text-on-surface truncate">
                  Tema {topic.topic_number}: {topic.title}
                </p>
                <ImportanceBadge topic={topic} />
                {note && (
                  <span title={`Apuntes · ${note.word_count} palabras`} className="material-symbols-outlined text-[16px] text-primary/70 shrink-0">
                    edit_note
                  </span>
                )}
              </div>
              {overdue && (
                <span className="text-[10px] font-bold text-error flex items-center gap-1 mt-0.5">
                  <span className="material-symbols-outlined text-[12px]">warning</span>
                  Pendiente de repaso
                </span>
              )}
            </div>
          </div>
        </td>
        <td className="px-5 py-5 hidden md:table-cell">
          <MasteryBar topic={topic} size="sm" />
        </td>
        <td className="px-5 py-5 text-sm text-on-surface-variant hidden lg:table-cell">
          {formatRelative(topic.last_studied_at)}
        </td>
        <td className="px-6 py-5 text-right">
          <span className={`material-symbols-outlined text-on-surface-variant text-xl transition-transform duration-200 ${expanded ? 'rotate-180' : ''}`}>
            expand_more
          </span>
        </td>
      </tr>

      {expanded && (
        <tr>
          <td colSpan={4} className="px-0 py-0">
            <div className="mx-6 mb-4 rounded-xl bg-surface-container-low/60 border border-outline-variant/20 px-6 py-5">
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-5">
                <div>
                  <p className="text-xs text-on-surface-variant mb-1.5">Estado</p>
                  <span className={`inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold ${badge.cls}`}>
                    {badge.label}
                  </span>
                </div>
                <div className="col-span-2 sm:col-span-1 lg:col-span-2">
                  <p className="text-xs text-on-surface-variant mb-1.5">Nivel de dominio</p>
                  <MasteryBar topic={topic} size="md" />
                </div>
                <Stat label="Último estudio"  value={formatRelative(topic.last_studied_at)} />
                <Stat
                  label="Próximo repaso"
                  value={topic.next_review_at ? formatRelative(topic.next_review_at) : '—'}
                  highlight={overdue}
                />
                <Stat
                  label="Intervalo actual"
                  value={`${topic.interval_days} ${topic.interval_days === 1 ? 'día' : 'días'}`}
                />
                <div>
                  <p className="text-xs text-on-surface-variant mb-1.5">Facilidad</p>
                  <div className="flex items-center gap-2">
                    <span className="text-sm font-bold text-on-surface">{parseFloat(topic.ease_factor).toFixed(2)}</span>
                    <div className="flex-1 h-1.5 bg-surface-container-highest rounded-full overflow-hidden min-w-[40px]">
                      <div
                        className="h-full bg-primary rounded-full"
                        style={{ width: `${Math.min(((parseFloat(topic.ease_factor) - 1.3) / (3.0 - 1.3)) * 100, 100)}%` }}
                      />
                    </div>
                  </div>
                </div>
                <Stat
                  label="Veces en simulacro"
                  value={topic.mock_exam_count > 0 ? topic.mock_exam_count : '—'}
                />
              </div>
              <div className="mt-5 pt-4 border-t border-outline-variant/20">
                <ForgettingCurve topicId={topic.topic_id} className="max-w-md" />
              </div>
              <div className="mt-5 pt-4 border-t border-outline-variant/20">
                <p className="text-xs text-on-surface-variant mb-1.5">Apuntes</p>
                <div className="flex flex-wrap items-center gap-3">
                  <button
                    type="button"
                    onClick={() => navigate(`/notes?topic=${topic.topic_id}`)}
                    className="flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary transition-opacity hover:opacity-90 active:scale-[0.97]"
                  >
                    <span className="material-symbols-outlined text-lg">edit_note</span>
                    {note ? 'Abrir apuntes' : 'Escribir apuntes'}
                  </button>
                  {note ? (
                    <p className="min-w-0 flex-1 text-xs text-on-surface-variant">
                      <span className="font-semibold text-on-surface">{note.word_count} palabras</span>
                      {note.preview && <> · <span className="italic">{note.preview.length > 110 ? `${note.preview.slice(0, 110)}…` : note.preview}</span></>}
                    </p>
                  ) : (
                    <p className="text-xs text-on-surface-variant">Todavía no has escrito nada de este tema.</p>
                  )}
                </div>
              </div>
              <div className="mt-5 pt-4 border-t border-outline-variant/20">
                <p className="text-xs text-on-surface-variant mb-1.5">Importancia</p>
                <ImportancePicker
                  value={importanceOf(topic)}
                  disabled={updateMutation.isPending}
                  onChange={(importance) => updateMutation.mutate({ id: topic.topic_id, payload: { importance } })}
                />
                <ImportanceNote className="mt-2" />
              </div>
            </div>
          </td>
        </tr>
      )}
    </tbody>
  )
}

// ─── Fila compacta en modo gestión ───────────────────────────────────────────

interface EditState { title: string; topic_number: string; category_id: number | null; importance: TopicImportance | null; exam_id: number | null }

// Selector de la prueba dueña de un tema (solo con varias pruebas)
function ExamSelect({ exams, value, onChange, className = '' }: {
  exams: Exam[]
  value: number | null
  onChange: (id: number) => void
  className?: string
}) {
  if (exams.length < 2) return null
  return (
    <select
      value={value ?? ''}
      onChange={(e) => onChange(Number(e.target.value))}
      className={`px-3 py-1.5 text-sm bg-surface-container border border-outline-variant rounded-lg ${className}`}
    >
      {exams.map((exam) => <option key={exam.id} value={exam.id}>{exam.position}. {exam.name}</option>)}
    </select>
  )
}

function ManageRow({ topic, note, exams, selected, onSelect, onSaved, onDeleted }: {
  topic: UserTopic
  note?: NoteSummary
  exams: Exam[]
  selected: boolean
  onSelect: (checked: boolean) => void
  onSaved: () => void
  onDeleted: () => void
}) {
  const [editing, setEditing] = useState(false)
  const [form, setForm] = useState<EditState>({
    title: topic.title,
    topic_number: String(topic.topic_number),
    category_id: topic.category_id,
    importance: importanceOf(topic),
    exam_id: topic.exam_id !== null ? Number(topic.exam_id) : null,
  })
  const [confirmDelete, setConfirmDelete] = useState(false)
  const titleRef = useRef<HTMLInputElement>(null)

  const updateMutation = useUpdateTopic()
  const deleteMutation = useDeleteTopic()

  useEffect(() => {
    if (editing) titleRef.current?.focus()
  }, [editing])

  function handleEdit() {
    setForm({ title: topic.title, topic_number: String(topic.topic_number), category_id: topic.category_id, importance: importanceOf(topic), exam_id: topic.exam_id !== null ? Number(topic.exam_id) : null })
    setEditing(true)
  }

  function handleCancel() {
    setEditing(false)
    setConfirmDelete(false)
  }

  function handleSave() {
    if (!form.title.trim()) return
    updateMutation.mutate(
      {
        id: topic.topic_id,
        payload: {
          title: form.title.trim(),
          topic_number: parseInt(form.topic_number, 10) || topic.topic_number,
          category_id: form.category_id,
          importance: form.importance,
          ...(form.exam_id !== null ? { exam_id: form.exam_id } : {}),
        },
      },
      {
        onSuccess: () => {
          setEditing(false)
          onSaved()
        },
      }
    )
  }

  function handleDeleteConfirm() {
    deleteMutation.mutate(topic.topic_id, {
      onSuccess: () => onDeleted(),
    })
  }

  if (editing) {
    return (
      <tr className="bg-primary/5 border-l-2 border-primary">
        <td className="pl-4 pr-2 py-3">
          <input
            type="number"
            min="1"
            value={form.topic_number}
            onChange={(e) => setForm((f) => ({ ...f, topic_number: e.target.value }))}
            className="w-14 px-2 py-1.5 text-sm bg-surface-container border border-outline-variant rounded-lg text-center"
          />
        </td>
        <td className="px-2 py-3">
          <input
            ref={titleRef}
            type="text"
            value={form.title}
            onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
            onKeyDown={(e) => { if (e.key === 'Enter') handleSave(); if (e.key === 'Escape') handleCancel() }}
            className="w-full px-3 py-1.5 text-sm bg-surface-container border border-outline-variant rounded-lg"
          />
          <div className="mt-2 flex items-center gap-2 flex-wrap">
            <span className="text-[11px] font-semibold text-on-surface-variant">Importancia:</span>
            <ImportancePicker
              size="sm"
              value={form.importance}
              onChange={(importance) => setForm((f) => ({ ...f, importance }))}
            />
          </div>
          {exams.length > 1 && (
            <div className="mt-2 flex items-center gap-2 flex-wrap">
              <span className="text-[11px] font-semibold text-on-surface-variant">Prueba:</span>
              <ExamSelect exams={exams} value={form.exam_id} onChange={(exam_id) => setForm((f) => ({ ...f, exam_id }))} />
            </div>
          )}
        </td>
        <td className="px-2 py-3 hidden sm:table-cell">
          <BlockSelect
            value={form.category_id}
            onChange={(id) => setForm((f) => ({ ...f, category_id: id }))}
            placeholder="Bloque (opcional)"
            size="sm"
          />
        </td>
        <td className="px-3 py-3 text-right whitespace-nowrap">
          <div className="flex items-center justify-end gap-2">
            <button
              type="button"
              onClick={handleSave}
              disabled={updateMutation.isPending || !form.title.trim()}
              className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-primary text-on-primary disabled:opacity-50 hover:bg-primary/90 active:scale-[0.97] transition-all"
            >
              {updateMutation.isPending
                ? <span className="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                : <span className="material-symbols-outlined text-sm">check</span>}
              Guardar
            </button>
            <button
              type="button"
              onClick={handleCancel}
              className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest active:scale-[0.97] transition-all"
            >
              Cancelar
            </button>
          </div>
        </td>
      </tr>
    )
  }

  if (confirmDelete) {
    return (
      <tr className="bg-error/5 border-l-2 border-error">
        <td colSpan={4} className="px-4 py-3">
          <div className="flex items-center justify-between gap-3 flex-wrap">
            <span className="text-sm text-on-surface">
              ¿Eliminar <strong>Tema {topic.topic_number}: {topic.title}</strong>?
              {note && (
                <span className="mt-0.5 block text-xs font-semibold text-error">
                  Se borrarán también tus apuntes de este tema ({note.word_count} palabras).
                </span>
              )}
            </span>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={handleDeleteConfirm}
                disabled={deleteMutation.isPending}
                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-error text-on-error disabled:opacity-50 hover:bg-error/90 active:scale-[0.97] transition-all"
              >
                {deleteMutation.isPending
                  ? <span className="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                  : <span className="material-symbols-outlined text-sm">delete</span>}
                Eliminar
              </button>
              <button
                type="button"
                onClick={handleCancel}
                className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest active:scale-[0.97] transition-all"
              >
                Cancelar
              </button>
            </div>
          </div>
        </td>
      </tr>
    )
  }

  return (
    <tr className="group hover:bg-surface-container-low/30 transition-colors">
      <td className="pl-4 pr-2 py-3">
        <div className="flex items-center gap-3">
          <input
            type="checkbox"
            checked={selected}
            onChange={(e) => onSelect(e.target.checked)}
            className="w-4 h-4 rounded accent-primary cursor-pointer"
            onClick={(e) => e.stopPropagation()}
          />
          <span className="text-xs font-bold text-on-surface-variant w-6 text-center">{topic.topic_number}</span>
        </div>
      </td>
      <td className="px-2 py-3">
        <div className="flex items-center gap-2">
          <p className="text-sm font-semibold text-on-surface">{topic.title}</p>
          <ImportanceBadge topic={topic} />
        </div>
        {exams.length > 1 && (
          <p className="text-[11px] text-on-surface-variant mt-0.5">
            {exams.find((e) => e.id === Number(topic.exam_id))?.name ?? 'Sin prueba'}
          </p>
        )}
      </td>
      <td className="px-2 py-3 hidden sm:table-cell">
        {topic.category
          ? (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-primary/10 text-primary text-xs font-semibold">
              <span className="material-symbols-outlined text-[11px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
              {topic.category}
            </span>
          )
          : <span className="text-xs text-on-surface-variant/40 italic">Sin bloque</span>}
      </td>
      <td className="px-3 py-3 text-right">
        <div className="flex items-center justify-end gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
          <button
            type="button"
            onClick={handleEdit}
            title="Editar"
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-primary/10 hover:text-primary transition-colors"
          >
            <span className="material-symbols-outlined text-lg">edit</span>
          </button>
          <button
            type="button"
            onClick={() => setConfirmDelete(true)}
            title="Eliminar"
            className="p-1.5 rounded-lg text-on-surface-variant hover:bg-error/10 hover:text-error transition-colors"
          >
            <span className="material-symbols-outlined text-lg">delete</span>
          </button>
        </div>
      </td>
    </tr>
  )
}

// ─── Modal para añadir un tema ────────────────────────────────────────────────

function AddTopicModal({ nextNumber, exams, defaultExamId, onClose, onAdded }: {
  nextNumber: number
  exams: Exam[]
  defaultExamId: number | null
  onClose: () => void
  onAdded: () => void
}) {
  const [title, setTitle] = useState('')
  const [number, setNumber] = useState(String(nextNumber))
  const [categoryId, setCategoryId] = useState<number | null>(null)
  const [importance, setImportance] = useState<TopicImportance | null>(null)
  const [examId, setExamId] = useState<number | null>(defaultExamId ?? exams[0]?.id ?? null)
  const createMutation = useCreateTopic()
  const inputRef = useRef<HTMLInputElement>(null)

  useEffect(() => { inputRef.current?.focus() }, [])

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!title.trim()) return
    createMutation.mutate(
      {
        title: title.trim(),
        topic_number: parseInt(number, 10) || nextNumber,
        category_id: categoryId,
        importance,
        exam_id: examId,
      },
      { onSuccess: () => { onAdded(); onClose() } }
    )
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm" onClick={onClose}>
      <div
        className="bg-surface rounded-2xl shadow-xl w-full max-w-md p-6"
        onClick={(e) => e.stopPropagation()}
      >
        <h3 className="text-lg font-headline font-bold text-on-surface mb-4">Añadir tema</h3>
        <form onSubmit={handleSubmit} className="space-y-3">
          <div className="flex gap-3">
            <div className="w-24">
              <label className="text-xs font-semibold text-on-surface-variant mb-1 block">Nº</label>
              <input
                type="number"
                min="1"
                value={number}
                onChange={(e) => setNumber(e.target.value)}
                className="w-full px-3 py-2 text-sm bg-surface-container border border-outline-variant rounded-xl"
              />
            </div>
            <div className="flex-1">
              <label className="text-xs font-semibold text-on-surface-variant mb-1 block">Título *</label>
              <input
                ref={inputRef}
                type="text"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="Nombre del tema"
                className="w-full px-3 py-2 text-sm bg-surface-container border border-outline-variant rounded-xl"
              />
            </div>
          </div>
          <div>
            <label className="text-xs font-semibold text-on-surface-variant mb-1 block">Bloque (opcional)</label>
            <BlockSelect
              value={categoryId}
              onChange={(id) => setCategoryId(id)}
              placeholder="Selecciona o crea un bloque"
            />
          </div>
          <div>
            {exams.length > 1 && (
              <div className="mb-3">
                <label className="text-xs font-semibold text-on-surface-variant mb-1 block">Prueba</label>
                <ExamSelect exams={exams} value={examId} onChange={setExamId} className="w-full rounded-xl py-2" />
              </div>
            )}
            <label className="text-xs font-semibold text-on-surface-variant mb-1 block">Importancia (opcional)</label>
            <ImportancePicker value={importance} onChange={setImportance} />
            <ImportanceNote className="mt-2" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={onClose} className="px-4 py-2 text-sm font-semibold rounded-xl bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest active:scale-[0.97] transition-all">
              Cancelar
            </button>
            <button
              type="submit"
              disabled={createMutation.isPending || !title.trim()}
              className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold rounded-xl bg-primary text-on-primary disabled:opacity-50 hover:bg-primary/90 active:scale-[0.97] transition-all"
            >
              {createMutation.isPending
                ? <span className="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                : <span className="material-symbols-outlined text-sm">add</span>}
              Añadir
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

// ─── Métrica card ─────────────────────────────────────────────────────────────

function MetricCard({ label, value, valueClass = '' }: { label: string; value: string | number; valueClass?: string }) {
  return (
    <div className="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/5 transition-all hover:shadow-md hover:-translate-y-0.5">
      <p className="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">{label}</p>
      <p className={`text-3xl font-headline font-extrabold ${valueClass}`}>{value}</p>
    </div>
  )
}

// ─── Cabecera de bloque ───────────────────────────────────────────────────────

function BlockHeader({ name, count, mastered }: { name: string | null; count: number; mastered: number }) {
  return (
    <thead>
      <tr>
        <th colSpan={4} className="px-6 pt-5 pb-2">
          <div className="flex items-center gap-2">
            <span className="material-symbols-outlined text-primary text-base" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
            <span className="text-sm font-bold text-on-surface">
              {name ?? 'Sin bloque'}
            </span>
            <span className="text-xs text-on-surface-variant ml-1">
              {mastered}/{count} dominados
            </span>
            <div className="flex-1 h-1 bg-surface-container-high rounded-full ml-2 overflow-hidden">
              <div
                className="h-full bg-primary/40 rounded-full"
                style={{ width: count > 0 ? `${Math.round((mastered / count) * 100)}%` : '0%' }}
              />
            </div>
          </div>
        </th>
      </tr>
    </thead>
  )
}

// ─── Página ───────────────────────────────────────────────────────────────────

const SORT_OPTIONS: { key: SortKey; label: string }[] = [
  { key: 'number',       label: 'Nº'            },
  { key: 'importance',   label: 'Importancia'   },
  { key: 'status',       label: 'Estado'         },
  { key: 'mastery',      label: 'Dominio'        },
  { key: 'last_studied', label: 'Último estudio' },
  { key: 'next_review',  label: 'Próx. repaso'   },
]

export function Topics() {
  const { data, isLoading } = useTopics()
  const deleteBatch  = useDeleteTopicsBatch()
  const deleteAll    = useDeleteAllTopics()

  const [sortKey, setSortKey]       = useState<SortKey>('number')
  const [search, setSearch]         = useState('')
  const [filterBlock, setFilterBlock] = useState<string | null | 'all'>('all')
  const [expandedId, setExpandedId] = useState<number | null>(null)
  const [manageMode, setManageMode] = useState(false)
  const [selected, setSelected]     = useState<Set<number>>(new Set())
  const [showAddModal, setShowAddModal] = useState(false)
  const [confirmDeleteAll, setConfirmDeleteAll] = useState(false)
  const [filterExam, setFilterExam] = useState<number | null>(null)
  const { data: examsData } = useExams()
  const exams = useMemo(() => examsData?.exams ?? [], [examsData])

  const topics = useMemo(() => data?.topics ?? [], [data])
  const { data: notesSummary } = useNotesSummary()
  const noteByTopic = useMemo(() => new Map((notesSummary ?? []).map((n) => [n.topic_id, n])), [notesSummary])

  const mastered = topics.filter((t) => t.status === 'mastered').length
  const atRisk   = topics.filter((t) => isDue(t.next_review_at) && t.status !== 'not_started').length
  const progress = topics.length > 0 ? Math.round((mastered / topics.length) * 100) : 0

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
    let base = q
      ? topics.filter((t) => t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q))
      : topics
    if (filterBlock !== 'all') {
      base = base.filter((t) => (t.category ?? null) === filterBlock)
    }
    // Temario de una prueba: sus temas propios y los que incluye de otras
    const exam = exams.find((e) => e.id === filterExam)
    if (exam) {
      base = base.filter((t) => exam.effective_topic_ids.includes(Number(t.topic_id)))
    }
    return sortTopics(base, sortKey)
  }, [topics, sortKey, search, filterBlock, exams, filterExam])

  // Group filtered topics by block when not searching and not filtering by specific block
  const showGrouped = sortKey === 'number' && !search && filterBlock === 'all' && hasBlocks && !manageMode

  const groupedTopics = useMemo(() => {
    if (!showGrouped) return null
    const groups = new Map<string | null, UserTopic[]>()
    for (const t of filtered) {
      const key = t.category ?? null
      if (!groups.has(key)) groups.set(key, [])
      groups.get(key)!.push(t)
    }
    // Sort groups: named blocks first (alphabetically), then null
    return [...groups.entries()].sort(([a], [b]) => {
      if (a === null && b === null) return 0
      if (a === null) return 1
      if (b === null) return -1
      return a.localeCompare(b)
    })
  }, [filtered, showGrouped])

  function toggleManageMode() {
    setManageMode((v) => !v)
    setSelected(new Set())
    setConfirmDeleteAll(false)
    setExpandedId(null)
  }

  function toggleSelect(id: number, checked: boolean) {
    setSelected((prev) => {
      const next = new Set(prev)
      if (checked) next.add(id); else next.delete(id)
      return next
    })
  }

  function toggleSelectAll(checked: boolean) {
    setSelected(checked ? new Set(filtered.map((t) => t.topic_id)) : new Set())
  }

  const allSelected = filtered.length > 0 && filtered.every((t) => selected.has(t.topic_id))
  const someSelected = selected.size > 0

  function handleDeleteSelected() {
    // Borrar un tema borra también sus apuntes: se pide confirmación si alguno de los elegidos los tiene
    const withNotes = [...selected].filter((id) => noteByTopic.has(Number(id))).length
    if (withNotes > 0 && !window.confirm(
      `${withNotes === 1 ? 'Uno de los temas seleccionados tiene apuntes' : `${withNotes} de los temas seleccionados tienen apuntes`} y se borrarán con ${withNotes === 1 ? 'él' : 'ellos'}. ¿Continuar?`,
    )) return
    deleteBatch.mutate([...selected], {
      onSuccess: () => setSelected(new Set()),
    })
  }

  function handleDeleteAll() {
    deleteAll.mutate(undefined, {
      onSuccess: () => {
        setSelected(new Set())
        setConfirmDeleteAll(false)
        setManageMode(false)
      },
    })
  }

  if (isLoading) {
    return (
      <div className="max-w-6xl mx-auto px-6 py-8 space-y-4 animate-pulse">
        <div className="grid grid-cols-4 gap-6">
          {Array.from({ length: 4 }).map((_, i) => <div key={i} className="h-24 bg-surface-container rounded-xl" />)}
        </div>
        <div className="h-96 bg-surface-container rounded-2xl" />
      </div>
    )
  }

  return (
    <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

      {/* Cabecera */}
      <header className="mb-8 flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h2 className="text-3xl font-headline font-extrabold tracking-tight mb-1">Gestión de Temas</h2>
          <p className="text-on-surface-variant text-sm">Organiza y supervisa tu progreso de estudio para la oposición.</p>
        </div>
        {topics.length > 0 && (
          <button
            type="button"
            onClick={toggleManageMode}
            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold transition-all active:scale-[0.97] ${
              manageMode
                ? 'bg-primary text-on-primary hover:bg-primary/90'
                : 'bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest'
            }`}
          >
            <span className="material-symbols-outlined text-lg">
              {manageMode ? 'close' : 'tune'}
            </span>
            {manageMode ? 'Salir de gestión' : 'Gestionar temas'}
          </button>
        )}
      </header>

      {/* Métricas */}
      {topics.length > 0 && (
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
          <MetricCard label="Total temas"     value={topics.length} />
          <MetricCard label="Dominados"       value={mastered}  valueClass="text-primary" />
          <MetricCard label="En riesgo"       value={atRisk}    valueClass={atRisk > 0 ? 'text-error' : ''} />
          <MetricCard label="Progreso global" value={`${progress}%`} />
        </div>
      )}

      <ExamSelector exams={exams} value={filterExam} onChange={setFilterExam} allLabel="Todas" className="mb-4" />

      {/* Tabla */}
      <div className="bg-surface-container-lowest rounded-2xl overflow-hidden border border-outline-variant/10">

        {/* Toolbar */}
        <div className="px-6 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-outline-variant/10 bg-surface-container-low/30">
          {manageMode ? (
            /* Toolbar modo gestión */
            <div className="flex flex-wrap items-center gap-2 w-full">
              <button
                type="button"
                onClick={() => setShowAddModal(true)}
                className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold bg-primary text-on-primary hover:bg-primary/90 active:scale-[0.97] transition-all"
              >
                <span className="material-symbols-outlined text-lg">add</span>
                Añadir tema
              </button>

              <div className="flex-1" />

              {someSelected && (
                <button
                  type="button"
                  onClick={handleDeleteSelected}
                  disabled={deleteBatch.isPending}
                  className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold bg-error-container text-on-error-container disabled:opacity-50 hover:bg-error-container/70 active:scale-[0.97] transition-all"
                >
                  {deleteBatch.isPending
                    ? <span className="material-symbols-outlined text-lg animate-spin">progress_activity</span>
                    : <span className="material-symbols-outlined text-lg">delete</span>}
                  Eliminar seleccionados ({selected.size})
                </button>
              )}

              {confirmDeleteAll ? (
                <div className="flex items-center gap-2">
                  <span className="text-xs text-on-surface-variant">¿Eliminar todos? También se borrarán tus apuntes.</span>
                  <button
                    type="button"
                    onClick={handleDeleteAll}
                    disabled={deleteAll.isPending}
                    className="inline-flex items-center gap-1 px-3 py-2 rounded-xl text-sm font-semibold bg-error text-on-error disabled:opacity-50 hover:bg-error/90 active:scale-[0.97] transition-all"
                  >
                    {deleteAll.isPending
                      ? <span className="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                      : null}
                    Sí, eliminar todos
                  </button>
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAll(false)}
                    className="px-3 py-2 rounded-xl text-sm font-semibold bg-surface-container-high text-on-surface-variant hover:bg-surface-container-highest active:scale-[0.97] transition-all"
                  >
                    Cancelar
                  </button>
                </div>
              ) : (
                <button
                  type="button"
                  onClick={() => setConfirmDeleteAll(true)}
                  className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold bg-surface-container-high text-error hover:bg-error/10 active:scale-[0.97] transition-all"
                >
                  <span className="material-symbols-outlined text-lg">delete_sweep</span>
                  Eliminar todos
                </button>
              )}
            </div>
          ) : (
            /* Toolbar modo normal */
            <div className="flex flex-col gap-3 w-full">
              <div className="flex items-center gap-3 flex-wrap">
                <div className="relative">
                  <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-sm">search</span>
                  <input
                    type="text"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Buscar temas..."
                    className="pl-9 pr-4 py-2 bg-surface-container-low border-none rounded-full text-sm w-56 focus:ring-2 focus:ring-primary/20 outline-none"
                  />
                </div>
                <div className="flex items-center gap-1.5 flex-wrap">
                  <span className="text-xs text-on-surface-variant mr-1">Ordenar:</span>
                  {SORT_OPTIONS.map((opt) => (
                    <button
                      key={opt.key}
                      type="button"
                      onClick={() => setSortKey(opt.key)}
                      className={`px-3 py-1.5 rounded-full text-xs font-semibold transition-all active:scale-[0.97] ${
                        sortKey === opt.key
                          ? 'bg-primary text-on-primary'
                          : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                      }`}
                    >
                      {opt.label}
                    </button>
                  ))}
                </div>
              </div>

              {/* Filtro por bloque */}
              {hasBlocks && (
                <div className="flex items-center gap-1.5 flex-wrap">
                  <span className="text-xs text-on-surface-variant mr-1">Bloque:</span>
                  <button
                    type="button"
                    onClick={() => setFilterBlock('all')}
                    className={`px-3 py-1.5 rounded-full text-xs font-semibold transition-all active:scale-[0.97] ${
                      filterBlock === 'all'
                        ? 'bg-primary text-on-primary'
                        : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                    }`}
                  >
                    Todos
                  </button>
                  {blocks.map((b) => (
                    <button
                      key={b.key ?? '__none__'}
                      type="button"
                      onClick={() => setFilterBlock(b.key)}
                      className={`inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold transition-all active:scale-[0.97] ${
                        filterBlock === b.key
                          ? 'bg-primary text-on-primary'
                          : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                      }`}
                    >
                      {b.key && <span className="material-symbols-outlined text-[11px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>}
                      {b.label}
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </div>

        {topics.length === 0 ? (
          <div className="flex flex-col items-center py-20 text-center">
            <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">menu_book</span>
            <p className="text-lg font-bold text-on-surface">Aún no hay temas</p>
            <p className="text-sm text-on-surface-variant mt-1 mb-6">Añade temas para empezar a organizar tu estudio.</p>
            <button
              type="button"
              onClick={() => setShowAddModal(true)}
              className="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-on-primary hover:bg-primary/90 active:scale-[0.97] transition-all"
            >
              <span className="material-symbols-outlined text-lg">add</span>
              Añadir primer tema
            </button>
          </div>
        ) : manageMode ? (
          /* ── Vista de gestión ── */
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-surface-container-low/50">
                    <th className="pl-4 pr-2 py-3">
                      <div className="flex items-center gap-3">
                        <input
                          type="checkbox"
                          checked={allSelected}
                          onChange={(e) => toggleSelectAll(e.target.checked)}
                          className="w-4 h-4 rounded accent-primary cursor-pointer"
                        />
                        <span className="text-xs font-bold text-on-surface-variant uppercase tracking-widest">Nº</span>
                      </div>
                    </th>
                    <th className="px-2 py-3 text-xs font-bold text-on-surface-variant uppercase tracking-widest">Título</th>
                    <th className="px-2 py-3 text-xs font-bold text-on-surface-variant uppercase tracking-widest hidden sm:table-cell">Bloque</th>
                    <th className="px-3 py-3" />
                  </tr>
                </thead>
                <tbody>
                  {filtered.map((topic) => (
                    <ManageRow
                      key={topic.id}
                      topic={topic}
                      note={noteByTopic.get(Number(topic.topic_id))}
                      exams={exams}
                      selected={selected.has(topic.topic_id)}
                      onSelect={(checked) => toggleSelect(topic.topic_id, checked)}
                      onSaved={() => {}}
                      onDeleted={() => setSelected((prev) => { const n = new Set(prev); n.delete(topic.topic_id); return n })}
                    />
                  ))}
                </tbody>
              </table>
            </div>
            <div className="px-6 py-3 bg-surface-container-low/30 border-t border-outline-variant/10">
              <span className="text-xs text-on-surface-variant">
                {topics.length} temas en total
                {someSelected && <span className="ml-3 font-semibold text-primary">· {selected.size} seleccionados</span>}
              </span>
            </div>
          </>
        ) : (
          /* ── Vista normal ── */
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
                {showGrouped && groupedTopics ? (
                  groupedTopics.map(([blockName, blockTopics]) => {
                    const blockMastered = blockTopics.filter((t) => t.status === 'mastered').length
                    return (
                      <React.Fragment key={blockName ?? '__none__'}>
                        <BlockHeader name={blockName} count={blockTopics.length} mastered={blockMastered} />
                        {blockTopics.map((topic) => (
                          <TopicRow
                            key={topic.id}
                            topic={topic}
                            note={noteByTopic.get(Number(topic.topic_id))}
                            expanded={expandedId === topic.id}
                            onToggle={() => setExpandedId(expandedId === topic.id ? null : topic.id)}
                          />
                        ))}
                      </React.Fragment>
                    )
                  })
                ) : (
                  <>
                    <thead>
                      <tr className="bg-surface-container-low/50">
                        <th className="px-6 py-4 text-xs font-bold text-on-surface-variant uppercase tracking-widest">Nombre del tema</th>
                        <th className="px-5 py-4 text-xs font-bold text-on-surface-variant uppercase tracking-widest hidden md:table-cell">Nivel de dominio</th>
                        <th className="px-5 py-4 text-xs font-bold text-on-surface-variant uppercase tracking-widest hidden lg:table-cell">Último estudio</th>
                        <th className="px-6 py-4" />
                      </tr>
                    </thead>
                    {filtered.map((topic) => (
                      <TopicRow
                        key={topic.id}
                        topic={topic}
                        note={noteByTopic.get(Number(topic.topic_id))}
                        expanded={expandedId === topic.id}
                        onToggle={() => setExpandedId(expandedId === topic.id ? null : topic.id)}
                      />
                    ))}
                  </>
                )}
              </table>
            </div>

            <div className="px-6 py-3 bg-surface-container-low/30 border-t border-outline-variant/10">
              <span className="text-xs text-on-surface-variant">
                {search || filterBlock !== 'all' ? `${filtered.length} de ${topics.length} temas` : `${topics.length} temas en total`}
                {atRisk > 0 && (
                  <span className="ml-3 text-error font-semibold">· {atRisk} pendientes de repaso</span>
                )}
              </span>
            </div>
          </>
        )}
      </div>

      {/* Modal añadir tema */}
      {showAddModal && (
        <AddTopicModal
          nextNumber={topics.length + 1}
          exams={exams}
          defaultExamId={filterExam}
          onClose={() => setShowAddModal(false)}
          onAdded={() => {}}
        />
      )}
    </div>
  )
}
