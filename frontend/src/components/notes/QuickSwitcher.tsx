import { useEffect, useMemo, useRef, useState } from 'react'
import type { AnnexSummary, NoteRef, NoteSummary, UserTopic } from '../../types'
import { useNotesSearch } from '../../hooks/useNotes'
import { topicMatches } from './noteUtils'

interface Row {
  ref: NoteRef
  title: string
  subtitle: string
  icon: string
}

// Buscador rápido (Ctrl/⌘ + K) para saltar a cualquier tema, anexo o texto escrito en tus apuntes
export function QuickSwitcher({ topics, annexes, summary, onSelect, onClose }: {
  topics: UserTopic[]
  annexes: AnnexSummary[]
  summary: NoteSummary[]
  onSelect: (ref: NoteRef) => void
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
    const topicById = new Map(topics.map((t) => [Number(t.topic_id), t]))
    const annexById = new Map(annexes.map((a) => [a.id, a]))

    const topicRow = (t: UserTopic, snippet?: string): Row => ({
      ref: { kind: 'topic', id: Number(t.topic_id) },
      title: `Tema ${t.topic_number}: ${t.title}`,
      subtitle: snippet ?? t.category ?? 'Sin bloque',
      icon: withNote.has(Number(t.topic_id)) ? 'description' : 'article',
    })
    const annexRow = (a: AnnexSummary, snippet?: string): Row => {
      const parent = a.topic_id ? topicById.get(a.topic_id) : null
      return { ref: { kind: 'annex', id: a.id }, title: a.title, subtitle: snippet ?? (parent ? `Anexo · Tema ${parent.topic_number}` : 'Anexo suelto'), icon: 'menu_book' }
    }

    const q = query.trim().toLowerCase()
    if (!q) {
      const recent = summary.map((n) => topicById.get(n.topic_id)).filter((t): t is UserTopic => !!t).map((t) => topicRow(t))
      const rest = topics.filter((t) => !withNote.has(Number(t.topic_id))).map((t) => topicRow(t))
      return [...annexes.map((a) => annexRow(a)), ...recent, ...rest].slice(0, 12)
    }

    const byTitle: Row[] = [
      ...annexes.filter((a) => a.title.toLowerCase().includes(q)).map((a) => annexRow(a)),
      ...topics.filter((t) => topicMatches(t, q)).map((t) => topicRow(t)),
    ].slice(0, 8)
    const seen = new Set(byTitle.map((r) => `${r.ref.kind}${r.ref.id}`))
    const byContent: Row[] = []
    for (const h of hits) {
      if (seen.has(`${h.kind}${h.id}`)) continue
      if (h.kind === 'topic' && topicById.has(h.id)) byContent.push(topicRow(topicById.get(h.id) as UserTopic, h.snippet))
      if (h.kind === 'annex' && annexById.has(h.id)) byContent.push(annexRow(annexById.get(h.id) as AnnexSummary, h.snippet))
    }
    return [...byTitle, ...byContent]
  }, [query, topics, annexes, summary, hits])

  const active = Math.min(index, Math.max(rows.length - 1, 0))

  useEffect(() => {
    listRef.current?.querySelector<HTMLElement>(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' })
  }, [active])

  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'Escape') { onClose(); return }
    if (e.key === 'ArrowDown') { e.preventDefault(); setIndex(Math.min(active + 1, rows.length - 1)) }
    if (e.key === 'ArrowUp') { e.preventDefault(); setIndex(Math.max(active - 1, 0)) }
    if (e.key === 'Enter' && rows[active]) { e.preventDefault(); onSelect(rows[active].ref) }
  }

  return (
    <div className="fixed inset-0 z-[75] flex items-start justify-center bg-black/35 p-4 pt-[12vh]" onMouseDown={onClose}>
      <div className="w-full max-w-xl overflow-hidden rounded-2xl bg-surface-container-lowest shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <div className="flex items-center gap-2 border-b border-outline-variant/50 px-4">
          <span className="material-symbols-outlined text-on-surface-variant">search</span>
          <input
            autoFocus
            value={query}
            onChange={(e) => { setQuery(e.target.value); setIndex(0) }}
            onKeyDown={onKeyDown}
            placeholder="Buscar un tema, un anexo o un texto de tus apuntes…"
            className="w-full bg-transparent py-3.5 text-base outline-none"
          />
          <kbd className="rounded border border-outline-variant/60 px-1.5 text-[11px] text-on-surface-variant">Esc</kbd>
        </div>
        <div ref={listRef} className="max-h-[52vh] overflow-y-auto p-1.5">
          {!query.trim() && <p className="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Anexos y recientes</p>}
          {rows.map((row, i) => (
            <button
              key={`${row.ref.kind}${row.ref.id}`}
              type="button"
              data-index={i}
              onClick={() => onSelect(row.ref)}
              onMouseMove={() => setIndex(i)}
              className={`flex w-full items-start gap-3 rounded-lg px-3 py-2 text-left ${i === active ? 'bg-primary-fixed/60' : ''}`}
            >
              <span className={`material-symbols-outlined mt-0.5 text-[20px] ${row.ref.kind === 'annex' ? 'text-primary' : 'text-on-surface-variant'}`}>{row.icon}</span>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-semibold text-on-surface">{row.title}</span>
                <span className="block truncate text-xs text-on-surface-variant">{row.subtitle}</span>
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
