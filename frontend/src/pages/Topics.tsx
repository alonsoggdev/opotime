import { useState, useMemo } from 'react'
import { useTopics } from '../hooks/useTopics'
import type { UserTopic } from '../types'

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

function masteryPercent(topic: UserTopic): number {
  if (topic.status === 'not_started' || topic.study_count === 0) return 0
  const ef = parseFloat(topic.ease_factor)
  return Math.round(Math.min(((ef - 1.3) / (3.5 - 1.3)) * 100, 100))
}

// ─── Ordenación ───────────────────────────────────────────────────────────────

type SortKey = 'number' | 'status' | 'last_studied' | 'next_review' | 'mastery'

const STATUS_ORDER: Record<UserTopic['status'], number> = {
  not_started: 0, in_progress: 1, mastered: 2,
}

function sortTopics(topics: UserTopic[], key: SortKey): UserTopic[] {
  return [...topics].sort((a, b) => {
    switch (key) {
      case 'number':  return a.topic_number - b.topic_number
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

function TopicRow({ topic, expanded, onToggle }: {
  topic: UserTopic
  expanded: boolean
  onToggle: () => void
}) {
  const overdue = isDue(topic.next_review_at) && topic.status !== 'not_started'
  const badge   = STATUS_BADGE[topic.status]

  return (
    <tbody>
      {/* Fila principal */}
      <tr
        className="group hover:bg-surface-container-low/40 transition-colors cursor-pointer"
        onClick={onToggle}
      >
        {/* Nombre */}
        <td className="px-6 py-5">
          <div className="flex items-center gap-4">
            <div className={`w-1 h-10 rounded-full shrink-0 ${accentColor(topic)}`} />
            <div className="min-w-0">
              <p className="font-headline font-bold text-on-surface truncate">
                Tema {topic.topic_number}: {topic.title}
              </p>
              {overdue ? (
                <span className="text-[10px] font-bold text-error flex items-center gap-1 mt-0.5">
                  <span className="material-symbols-outlined text-[12px]">warning</span>
                  Pendiente de repaso
                </span>
              ) : topic.category ? (
                <span className="text-[10px] font-bold text-on-surface-variant/50 mt-0.5 block">{topic.category}</span>
              ) : null}
            </div>
          </div>
        </td>

        {/* Nivel de dominio */}
        <td className="px-5 py-5 hidden md:table-cell">
          <MasteryBar topic={topic} size="sm" />
        </td>

        {/* Último estudio */}
        <td className="px-5 py-5 text-sm text-on-surface-variant hidden lg:table-cell">
          {formatRelative(topic.last_studied_at)}
        </td>

        {/* Chevron */}
        <td className="px-6 py-5 text-right">
          <span className={`material-symbols-outlined text-on-surface-variant text-xl transition-transform duration-200 ${expanded ? 'rotate-180' : ''}`}>
            expand_more
          </span>
        </td>
      </tr>

      {/* Panel acordeón */}
      {expanded && (
        <tr>
          <td colSpan={4} className="px-0 py-0">
            <div className="mx-6 mb-4 rounded-xl bg-surface-container-low/60 border border-outline-variant/20 px-6 py-5">
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-5">
                {/* Estado */}
                <div>
                  <p className="text-xs text-on-surface-variant mb-1.5">Estado</p>
                  <span className={`inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold ${badge.cls}`}>
                    {badge.label}
                  </span>
                </div>

                {/* Nivel de dominio */}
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

                {/* Facilidad */}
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
            </div>
          </td>
        </tr>
      )}
    </tbody>
  )
}

// ─── Métrica card ─────────────────────────────────────────────────────────────

function MetricCard({ label, value, valueClass = '' }: { label: string; value: string | number; valueClass?: string }) {
  return (
    <div className="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/5">
      <p className="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1">{label}</p>
      <p className={`text-3xl font-headline font-extrabold ${valueClass}`}>{value}</p>
    </div>
  )
}

// ─── Página ───────────────────────────────────────────────────────────────────

const SORT_OPTIONS: { key: SortKey; label: string }[] = [
  { key: 'number',       label: 'Nº'            },
  { key: 'status',       label: 'Estado'         },
  { key: 'mastery',      label: 'Dominio'        },
  { key: 'last_studied', label: 'Último estudio' },
  { key: 'next_review',  label: 'Próx. repaso'   },
]

export function Topics() {
  const { data, isLoading } = useTopics()
  const [sortKey, setSortKey] = useState<SortKey>('number')
  const [search, setSearch]   = useState('')
  const [expandedId, setExpandedId] = useState<number | null>(null)

  const topics = data?.topics ?? []

  const mastered = topics.filter((t) => t.status === 'mastered').length
  const atRisk   = topics.filter((t) => isDue(t.next_review_at) && t.status !== 'not_started').length
  const progress = topics.length > 0 ? Math.round((mastered / topics.length) * 100) : 0

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase()
    const base = q
      ? topics.filter((t) => t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q))
      : topics
    return sortTopics(base, sortKey)
  }, [topics, sortKey, search])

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
      <header className="mb-8">
        <h2 className="text-3xl font-headline font-extrabold tracking-tight mb-1">Gestión de Temas</h2>
        <p className="text-on-surface-variant text-sm">Organiza y supervisa tu progreso de estudio para la oposición.</p>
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

      {/* Tabla */}
      <div className="bg-surface-container-lowest rounded-2xl overflow-hidden border border-outline-variant/10">

        {/* Toolbar */}
        <div className="px-6 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-outline-variant/10 bg-surface-container-low/30">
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
                className={`px-3 py-1.5 rounded-full text-xs font-semibold transition-colors ${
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

        {topics.length === 0 ? (
          <div className="flex flex-col items-center py-20 text-center">
            <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">menu_book</span>
            <p className="text-lg font-bold text-on-surface">Aún no hay temas</p>
            <p className="text-sm text-on-surface-variant mt-1">Añade temas desde la sección Hoy para empezar.</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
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
                    expanded={expandedId === topic.id}
                    onToggle={() => setExpandedId(expandedId === topic.id ? null : topic.id)}
                  />
                ))}
              </table>
            </div>

            <div className="px-6 py-3 bg-surface-container-low/30 border-t border-outline-variant/10">
              <span className="text-xs text-on-surface-variant">
                {search ? `${filtered.length} de ${topics.length} temas` : `${topics.length} temas en total`}
                {atRisk > 0 && (
                  <span className="ml-3 text-error font-semibold">· {atRisk} pendientes de repaso</span>
                )}
              </span>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
