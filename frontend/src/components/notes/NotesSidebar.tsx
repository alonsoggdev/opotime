import { useEffect, useMemo, useState } from 'react'
import type { NoteSummary, UserTopic } from '../../types'
import { useNotesSearch } from '../../hooks/useNotes'
import { relativeTime, topicMatches } from './noteUtils'

function TopicItem({ topic, note, active, onSelect }: { topic: UserTopic; note?: NoteSummary; active: boolean; onSelect: () => void }) {
  return (
    <button
      type="button"
      onClick={onSelect}
      className={`group flex w-full items-start gap-2 rounded-lg px-2 py-1.5 text-left transition-colors ${active ? 'bg-secondary-container text-on-secondary-container' : 'text-on-surface hover:bg-surface-container'}`}
    >
      <span className={`mt-0.5 shrink-0 rounded px-1.5 text-[11px] font-bold ${active ? 'bg-white/60' : 'bg-surface-container-high text-on-surface-variant'}`}>
        T{topic.topic_number}
      </span>
      <span className="min-w-0 flex-1">
        <span className="line-clamp-2 text-[13px] font-medium leading-snug">{topic.title}</span>
        {note && (
          <span className="mt-0.5 flex items-center gap-1 text-[11px] text-on-surface-variant">
            <span className="material-symbols-outlined text-[13px]">description</span>
            {note.word_count} {note.word_count === 1 ? 'palabra' : 'palabras'}
          </span>
        )}
      </span>
    </button>
  )
}

// Lista de temas (con sus apuntes) para moverse entre documentos, con búsqueda por título y por contenido
export function NotesSidebar({ topics, summary, selectedId, onSelect, onOpenSwitcher }: {
  topics: UserTopic[]
  summary: NoteSummary[]
  selectedId: number | null
  onSelect: (topicId: number) => void
  onOpenSwitcher: () => void
}) {
  const [query, setQuery] = useState('')
  const [debounced, setDebounced] = useState('')
  const [onlyNotes, setOnlyNotes] = useState(false)
  const [collapsed, setCollapsed] = useState<Set<string>>(new Set())

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(query), 300)
    return () => window.clearTimeout(t)
  }, [query])

  const noteByTopic = useMemo(() => new Map(summary.map((n) => [n.topic_id, n])), [summary])
  const topicById = useMemo(() => new Map(topics.map((t) => [Number(t.topic_id), t])), [topics])
  const { data: contentHits = [], isFetching } = useNotesSearch(debounced)

  const visible = useMemo(
    () => topics.filter((t) => topicMatches(t, query) && (!onlyNotes || noteByTopic.has(Number(t.topic_id)))),
    [topics, query, onlyNotes, noteByTopic],
  )

  const groups = useMemo(() => {
    const map = new Map<string, UserTopic[]>()
    for (const t of visible) {
      const key = t.category ?? 'Sin bloque'
      map.set(key, [...(map.get(key) ?? []), t])
    }
    return [...map.entries()]
  }, [visible])

  const recent = useMemo(
    () => summary.slice(0, 4).map((n) => topicById.get(n.topic_id)).filter((t): t is UserTopic => !!t),
    [summary, topicById],
  )

  const searching = query.trim().length > 0
  const titleIds = new Set(visible.map((t) => Number(t.topic_id)))
  const onlyInContent = contentHits.filter((h) => !titleIds.has(h.topic_id) && topicById.has(h.topic_id))

  function toggleGroup(name: string) {
    setCollapsed((cur) => {
      const next = new Set(cur)
      if (next.has(name)) next.delete(name); else next.add(name)
      return next
    })
  }

  return (
    <div className="flex h-full flex-col">
      <div className="space-y-2.5 border-b border-outline-variant/40 p-3">
        <div className="flex items-center justify-between px-1">
          <h2 className="font-headline text-base font-extrabold text-on-surface">Apuntes</h2>
          <span className="text-xs text-on-surface-variant">{summary.length} de {topics.length} temas</span>
        </div>
        <div className="relative">
          <span className="material-symbols-outlined pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[18px] text-on-surface-variant">search</span>
          <input
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Buscar tema o texto…"
            className="w-full rounded-lg border border-outline-variant/60 bg-surface-container-lowest py-2 pl-8 pr-14 text-sm outline-none focus:border-primary"
          />
          {query ? (
            <button type="button" onClick={() => setQuery('')} aria-label="Limpiar búsqueda" className="absolute right-1.5 top-1/2 -translate-y-1/2 rounded p-1 text-on-surface-variant hover:bg-surface-container-high">
              <span className="material-symbols-outlined text-[16px]">close</span>
            </button>
          ) : (
            <button type="button" onClick={onOpenSwitcher} title="Búsqueda rápida" className="absolute right-1.5 top-1/2 -translate-y-1/2 rounded border border-outline-variant/60 px-1 text-[10px] font-semibold text-on-surface-variant hover:bg-surface-container-high">
              Ctrl K
            </button>
          )}
        </div>
        <div className="flex gap-1.5 text-xs font-semibold">
          {[{ v: false, l: 'Todos' }, { v: true, l: 'Con apuntes' }].map((o) => (
            <button
              key={o.l}
              type="button"
              onClick={() => setOnlyNotes(o.v)}
              className={`rounded-full px-2.5 py-1 transition-colors ${onlyNotes === o.v ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'}`}
            >
              {o.l}
            </button>
          ))}
        </div>
      </div>

      <div className="flex-1 space-y-3 overflow-y-auto p-2">
        {!searching && !onlyNotes && recent.length > 0 && (
          <div>
            <p className="px-2 pb-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Recientes</p>
            {recent.map((t) => (
              <TopicItem key={`r-${t.topic_id}`} topic={t} note={noteByTopic.get(Number(t.topic_id))} active={false} onSelect={() => onSelect(Number(t.topic_id))} />
            ))}
          </div>
        )}

        {groups.map(([name, list]) => {
          const isCollapsed = collapsed.has(name) && !searching
          return (
            <div key={name}>
              <button type="button" onClick={() => toggleGroup(name)} className="flex w-full items-center gap-1 px-2 pb-1 text-left text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70 hover:text-on-surface">
                <span className={`material-symbols-outlined text-[16px] transition-transform ${isCollapsed ? '' : 'rotate-90'}`}>chevron_right</span>
                <span className="flex-1 truncate">{name}</span>
                <span className="font-semibold">{list.length}</span>
              </button>
              {!isCollapsed && list.map((t) => (
                <TopicItem key={t.topic_id} topic={t} note={noteByTopic.get(Number(t.topic_id))} active={selectedId === Number(t.topic_id)} onSelect={() => onSelect(Number(t.topic_id))} />
              ))}
            </div>
          )
        })}

        {searching && onlyInContent.length > 0 && (
          <div>
            <p className="px-2 pb-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Encontrado dentro de apuntes</p>
            {onlyInContent.map((hit) => {
              const topic = topicById.get(hit.topic_id)
              if (!topic) return null
              return (
                <button key={hit.topic_id} type="button" onClick={() => onSelect(hit.topic_id)} className="block w-full rounded-lg px-2 py-1.5 text-left hover:bg-surface-container">
                  <span className="block text-[13px] font-medium text-on-surface">T{topic.topic_number} · {topic.title}</span>
                  <span className="mt-0.5 line-clamp-2 text-xs text-on-surface-variant">{hit.snippet}</span>
                  <span className="text-[10px] text-on-surface-variant/70">{relativeTime(hit.updated_at)}</span>
                </button>
              )
            })}
          </div>
        )}

        {searching && groups.length === 0 && onlyInContent.length === 0 && (
          <p className="px-3 py-6 text-center text-sm text-on-surface-variant">
            {isFetching ? 'Buscando…' : 'Nada coincide con tu búsqueda.'}
          </p>
        )}
        {!searching && groups.length === 0 && (
          <p className="px-3 py-6 text-center text-sm text-on-surface-variant">Aún no has escrito apuntes. Elige un tema y empieza.</p>
        )}
      </div>
    </div>
  )
}
