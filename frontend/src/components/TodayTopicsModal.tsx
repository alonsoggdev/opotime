import { useMemo, useState } from 'react'
import type { UserTopic } from '../types'
import { useDailySession, useSetSessionTopics } from '../hooks/useDailySession'
import { useTopics } from '../hooks/useTopics'
import { sessionTopicIds } from '../utils/sessionTopics'

// Añadir, quitar o cambiar los temas de hoy en cualquier momento, también con la sesión en marcha.
// replaceId: solo cambia ese tema por otro.
export function TodayTopicsModal({ replaceId, onClose }: { replaceId?: number; onClose: () => void }) {
  const { data: session } = useDailySession()
  const { data: topicsData } = useTopics()
  const save = useSetSessionTopics()
  if (!session || !topicsData) return null

  const today = [...session.new_topics, ...session.extra_topics]
  return (
    <TopicsDialog
      topics={topicsData.topics}
      currentIds={sessionTopicIds(session)}
      lockedIds={today.filter((t) => t.studied).map((t) => t.topic_id)}
      replacing={topicsData.topics.find((t) => Number(t.topic_id) === replaceId) ?? null}
      hasCalendar={session.calendar?.type === 'nuevo'}
      isSaving={save.isPending}
      error={save.error}
      onConfirm={(ids) => save.mutate(ids, { onSuccess: onClose })}
      onClose={onClose}
    />
  )
}

function TopicsDialog({
  topics,
  currentIds,
  lockedIds,
  replacing,
  hasCalendar,
  isSaving,
  error,
  onConfirm,
  onClose,
}: {
  topics: UserTopic[]
  currentIds: number[]
  // Ya estudiados hoy: no se pueden quitar
  lockedIds: number[]
  // Tema que se cambia por otro: basta con elegir uno
  replacing: UserTopic | null
  hasCalendar: boolean
  isSaving: boolean
  error: Error | null
  onConfirm: (ids: number[]) => void
  onClose: () => void
}) {
  const [selected, setSelected] = useState<Set<number>>(new Set(currentIds))
  const [search, setSearch] = useState('')
  const [filterBlock, setFilterBlock] = useState<string | null | 'all'>('all')
  const [viewMode, setViewMode] = useState<'number' | 'blocks'>('number')

  const locked = new Set(lockedIds)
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
        if (replacing && currentIds.includes(Number(t.topic_id))) return false
        const matchSearch = !q || t.title.toLowerCase().includes(q) || String(t.topic_number).includes(q)
        const matchBlock = filterBlock === 'all' || (t.category ?? null) === filterBlock
        return matchSearch && matchBlock
      })
      // Los que ya están en la sesión, primero: así se quitan sin buscarlos
      .sort((a, b) => Number(currentIds.includes(Number(b.topic_id))) - Number(currentIds.includes(Number(a.topic_id))) || a.topic_number - b.topic_number)
  }, [topics, search, filterBlock, replacing, currentIds])

  function toggle(id: number) {
    if (replacing) {
      onConfirm(currentIds.map((x) => (x === Number(replacing.topic_id) ? id : x)))
      return
    }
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
    const isSelected = selected.has(Number(t.topic_id))
    const due = isDue(t)
    const studied = locked.has(Number(t.topic_id))

    return (
      <button
        type="button"
        onClick={() => toggle(Number(t.topic_id))}
        disabled={studied || isSaving}
        aria-pressed={replacing ? undefined : isSelected}
        className={`w-full flex items-center gap-3 px-4 py-3 text-left transition-all hover:bg-surface-container-low active:bg-surface-container cursor-pointer disabled:cursor-default disabled:opacity-60 ${isSelected ? 'bg-primary/5' : ''}`}
      >
        <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 transition-all ${
          isSelected ? 'bg-primary border-primary' : 'border-outline-variant'
        }`}>
          {isSelected && (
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
          {studied && <span className="text-[10px] font-bold text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-500/15 px-2 py-0.5 rounded-full">Hecho hoy</span>}
          {!studied && due && t.status !== 'not_started' && (
            <span className="text-[10px] font-bold text-error bg-error/10 px-2 py-0.5 rounded-full">Pendiente</span>
          )}
        </div>
      </button>
    )
  }

  return (
    <div role="dialog" aria-modal="true" aria-label="Temas de hoy" className="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/50 backdrop-blur-sm" onClick={onClose}>
      <div
        className="bg-surface w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl flex flex-col max-h-[90vh]"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Header */}
        <div className="flex items-start justify-between gap-3 px-5 pt-5 pb-4 border-b border-outline-variant/20 shrink-0">
          <div className="min-w-0">
            <h3 className="text-lg font-headline font-bold text-on-surface">{replacing ? `Cambiar el tema ${replacing.topic_number}` : 'Temas de hoy'}</h3>
            <p className="text-xs text-on-surface-variant mt-0.5">
              {replacing ? 'Elige por cuál lo cambias.' : `${selected.size} ${selected.size === 1 ? 'tema' : 'temas'}. Marca los que quieras añadir y desmarca los que no.`}
              {hasCalendar && ' Los temas nuevos que quites pasan a otro día del calendario.'}
            </p>
          </div>
          <div className="flex items-center gap-2 shrink-0">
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
            <button type="button" onClick={onClose} aria-label="Cerrar" className="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container-high transition-colors">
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
                    {blockTopics.filter((t) => selected.has(Number(t.topic_id))).length}/{blockTopics.length}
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

        {error && <p role="alert" className="px-5 pt-3 text-sm text-error">{error.message}</p>}

        {/* Footer */}
        <div className="px-5 py-4 border-t border-outline-variant/20 flex items-center gap-3 shrink-0">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2.5 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high active:scale-[0.97] transition-all"
          >
            Cancelar
          </button>
          {!replacing && (
            <button
              type="button"
              // Los de antes mantienen su orden y los añadidos van detrás
              onClick={() => onConfirm([...selected])}
              disabled={isSaving}
              className="flex-1 signature-gradient py-2.5 px-6 rounded-xl text-on-primary font-bold text-sm transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none"
            >
              {isSaving ? 'Guardando…' : 'Guardar'}
            </button>
          )}
        </div>
      </div>
    </div>
  )
}
