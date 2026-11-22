import { useEffect, useMemo, useRef, useState } from 'react'
import type { NoteSummary, UserTopic } from '../../types'
import { useNotesSearch } from '../../hooks/useNotes'
import { topicMatches } from './noteUtils'

interface Row {
  topic: UserTopic
  snippet?: string
  hasNote: boolean
}

// Buscador rápido (Ctrl/⌘ + K) para saltar a cualquier tema o a un texto escrito en tus apuntes
export function QuickSwitcher({ topics, summary, onSelect, onClose }: {
  topics: UserTopic[]
  summary: NoteSummary[]
  onSelect: (topicId: number) => void
  onClose: () => void
}) {
  const [query, setQuery] = useState('')
  const [debounced, setDebounced] = useState('')
  const [index, setIndex] = useState(0)
  const listRef = useRef<HTMLDivElement>(null)
  const { data: hits = [] } = useNotesSearch(debounced)

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(query), 250)
    return () => window.clearTimeout(t)
  }, [query])

  const rows = useMemo<Row[]>(() => {
    const withNote = new Set(summary.map((n) => n.topic_id))
    const byId = new Map(topics.map((t) => [Number(t.topic_id), t]))
    const q = query.trim()

    if (!q) {
      const recent = summary.map((n) => byId.get(n.topic_id)).filter((t): t is UserTopic => !!t)
      const rest = topics.filter((t) => !withNote.has(Number(t.topic_id)))
      return [...recent, ...rest].slice(0, 12).map((topic) => ({ topic, hasNote: withNote.has(Number(topic.topic_id)) }))
    }

    const byTitle = topics.filter((t) => topicMatches(t, q)).slice(0, 8)
    const seen = new Set(byTitle.map((t) => Number(t.topic_id)))
    const byContent = hits
      .filter((h) => !seen.has(h.topic_id) && byId.has(h.topic_id))
      .map((h) => ({ topic: byId.get(h.topic_id) as UserTopic, snippet: h.snippet, hasNote: true }))
    return [...byTitle.map((topic) => ({ topic, hasNote: withNote.has(Number(topic.topic_id)) })), ...byContent]
  }, [query, topics, summary, hits])

  const active = Math.min(index, Math.max(rows.length - 1, 0))

  useEffect(() => {
    listRef.current?.querySelector<HTMLElement>(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' })
  }, [active])

  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'Escape') { onClose(); return }
    if (e.key === 'ArrowDown') { e.preventDefault(); setIndex(Math.min(active + 1, rows.length - 1)) }
    if (e.key === 'ArrowUp') { e.preventDefault(); setIndex(Math.max(active - 1, 0)) }
    if (e.key === 'Enter' && rows[active]) { e.preventDefault(); onSelect(Number(rows[active].topic.topic_id)) }
  }

  return (
    <div className="fixed inset-0 z-[75] flex items-start justify-center bg-black/35 p-4 pt-[12vh]" onMouseDown={onClose}>
      <div className="w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <div className="flex items-center gap-2 border-b border-outline-variant/50 px-4">
          <span className="material-symbols-outlined text-on-surface-variant">search</span>
          <input
            autoFocus
            value={query}
            onChange={(e) => { setQuery(e.target.value); setIndex(0) }}
            onKeyDown={onKeyDown}
            placeholder="Buscar un tema o un texto de tus apuntes…"
            className="w-full bg-transparent py-3.5 text-base outline-none"
          />
          <kbd className="rounded border border-outline-variant/60 px-1.5 text-[11px] text-on-surface-variant">Esc</kbd>
        </div>
        <div ref={listRef} className="max-h-[52vh] overflow-y-auto p-1.5">
          {!query.trim() && <p className="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Recientes</p>}
          {rows.map((row, i) => (
            <button
              key={row.topic.topic_id}
              type="button"
              data-index={i}
              onClick={() => onSelect(Number(row.topic.topic_id))}
              onMouseMove={() => setIndex(i)}
              className={`flex w-full items-start gap-3 rounded-lg px-3 py-2 text-left ${i === active ? 'bg-primary-fixed/60' : ''}`}
            >
              <span className="material-symbols-outlined mt-0.5 text-[20px] text-on-surface-variant">{row.hasNote ? 'description' : 'article'}</span>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-semibold text-on-surface">Tema {row.topic.topic_number}: {row.topic.title}</span>
                <span className="block truncate text-xs text-on-surface-variant">{row.snippet ?? row.topic.category ?? 'Sin bloque'}</span>
              </span>
              {i === active && <span className="mt-1 text-[11px] text-on-surface-variant">↵</span>}
            </button>
          ))}
          {rows.length === 0 && <p className="px-3 py-8 text-center text-sm text-on-surface-variant">No se encontró nada.</p>}
        </div>
      </div>
    </div>
  )
}
