import { useEffect, useMemo, useState } from 'react'
import type { AnnexSummary, NoteRef, NoteSummary, UserTopic } from '../../types'
import { useNotesSearch } from '../../hooks/useNotes'
import { MOD, relativeTime, topicMatches } from './noteUtils'

const same = (a: NoteRef | null, kind: NoteRef['kind'], id: number) => a?.kind === kind && a.id === id

function TopicItem({ topic, note, active, onSelect, onAddAnnex }: {
  topic: UserTopic
  note?: NoteSummary
  active: boolean
  onSelect: () => void
  onAddAnnex?: () => void
}) {
  return (
    <div className={`group flex items-start rounded-lg transition-colors ${active ? 'bg-secondary-container text-on-secondary-container' : 'text-on-surface hover:bg-surface-container'}`}>
      <button type="button" onClick={onSelect} className="flex min-w-0 flex-1 items-start gap-2 px-2 py-1.5 text-left">
        <span className={`mt-0.5 shrink-0 rounded px-1.5 text-[11px] font-bold ${active ? 'bg-white/60 dark:bg-white/10' : 'bg-surface-container-high text-on-surface-variant'}`}>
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
      {onAddAnnex && (
        <button
          type="button"
          onClick={onAddAnnex}
          title="Añadir un anexo a este tema"
          aria-label={`Añadir un anexo al tema ${topic.topic_number}`}
          className="mr-1 mt-1 flex h-6 w-6 shrink-0 items-center justify-center rounded text-on-surface-variant opacity-0 transition-opacity hover:bg-on-surface/10 focus:opacity-100 group-hover:opacity-100"
        >
          <span className="material-symbols-outlined text-[16px]">post_add</span>
        </button>
      )}
    </div>
  )
}

function AnnexItem({ annex, active, nested, onSelect }: { annex: AnnexSummary; active: boolean; nested: boolean; onSelect: () => void }) {
  return (
    <button
      type="button"
      onClick={onSelect}
      className={`flex w-full items-center gap-2 rounded-lg py-1.5 pr-2 text-left transition-colors ${nested ? 'pl-8' : 'pl-2'} ${active ? 'bg-secondary-container text-on-secondary-container' : 'text-on-surface hover:bg-surface-container'}`}
    >
      <span className="material-symbols-outlined shrink-0 text-[16px] text-primary">menu_book</span>
      <span className="min-w-0 flex-1">
        <span className="line-clamp-2 text-[13px] font-medium leading-snug">{annex.title}</span>
        <span className="text-[11px] text-on-surface-variant">Anexo · {annex.word_count} {annex.word_count === 1 ? 'palabra' : 'palabras'}</span>
      </span>
    </button>
  )
}

// Lista de temas y anexos (con sus apuntes) para moverse entre documentos, con búsqueda por título y por contenido
export function NotesSidebar({ topics, annexes, summary, selected, onSelect, onOpenSwitcher, onCreateAnnex, onCollapse }: {
  topics: UserTopic[]
  annexes: AnnexSummary[]
  summary: NoteSummary[]
  selected: NoteRef | null
  onSelect: (ref: NoteRef) => void
  onOpenSwitcher: () => void
  // Abre el diálogo de nuevo anexo (con el tema que se indique ya elegido)
  onCreateAnnex: (topicId: number | null) => void
  // Pliega la lista (solo en escritorio)
  onCollapse?: () => void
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
  const annexById = useMemo(() => new Map(annexes.map((a) => [a.id, a])), [annexes])
  const annexesByTopic = useMemo(() => {
    const map = new Map<number, AnnexSummary[]>()
    for (const a of annexes) if (a.topic_id !== null && topicById.has(a.topic_id)) map.set(a.topic_id, [...(map.get(a.topic_id) ?? []), a])
    return map
  }, [annexes, topicById])
  const looseAnnexes = useMemo(() => annexes.filter((a) => a.topic_id === null || !topicById.has(a.topic_id)), [annexes, topicById])
  const { data: contentHits = [], isFetching } = useNotesSearch(debounced)

  const q = query.trim().toLowerCase()
  const annexMatches = (a: AnnexSummary) => !q || a.title.toLowerCase().includes(q)

  const visible = useMemo(
    () => topics.filter((t) => {
      const mine = annexesByTopic.get(Number(t.topic_id)) ?? []
      const matches = topicMatches(t, query) || mine.some(annexMatches)
      return matches && (!onlyNotes || noteByTopic.has(Number(t.topic_id)) || mine.length > 0)
    }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [topics, query, onlyNotes, noteByTopic, annexesByTopic],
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

  const searching = q.length > 0
  const shownLoose = looseAnnexes.filter((a) => annexMatches(a) && (!onlyNotes || a.word_count > 0))
  const listedIds = new Set([...visible.map((t) => `t${t.topic_id}`), ...annexes.filter(annexMatches).map((a) => `a${a.id}`)])
  const onlyInContent = contentHits.filter((h) => !listedIds.has(`${h.kind === 'topic' ? 't' : 'a'}${h.id}`) && (h.kind === 'topic' ? topicById.has(h.id) : annexById.has(h.id)))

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
        <div className="flex items-center gap-1 px-1">
          <h2 className="flex-1 font-headline text-base font-extrabold text-on-surface">Apuntes</h2>
          <button
            type="button"
            onClick={() => onCreateAnnex(selected?.kind === 'topic' ? selected.id : null)}
            title="Nuevo anexo (una fuente que amplía tus temas)"
            className="flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-primary hover:bg-primary-fixed/50"
          >
            <span className="material-symbols-outlined text-[16px]">post_add</span>
            Anexo
          </button>
          {onCollapse && (
            <button
              type="button"
              onClick={onCollapse}
              title={`Ocultar la lista (${MOD}+\\)`}
              aria-label="Ocultar la lista de temas"
              className="flex h-7 w-7 items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container-high"
            >
              <span className="material-symbols-outlined text-[18px]">left_panel_close</span>
            </button>
          )}
        </div>
        <div className="relative">
          <span className="material-symbols-outlined pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[18px] text-on-surface-variant">search</span>
          <input
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Buscar tema, anexo o texto…"
            className="w-full rounded-lg border border-outline-variant/60 bg-surface-container-lowest py-2 pl-8 pr-14 text-sm outline-none focus:border-primary"
          />
          {query ? (
            <button type="button" onClick={() => setQuery('')} aria-label="Limpiar búsqueda" className="absolute right-1.5 top-1/2 -translate-y-1/2 rounded p-1 text-on-surface-variant hover:bg-surface-container-high">
              <span className="material-symbols-outlined text-[16px]">close</span>
            </button>
          ) : (
            <button type="button" onClick={onOpenSwitcher} title="Búsqueda rápida" className="absolute right-1.5 top-1/2 -translate-y-1/2 rounded border border-outline-variant/60 px-1 text-[10px] font-semibold text-on-surface-variant hover:bg-surface-container-high">
              {MOD} K
            </button>
          )}
        </div>
        <div className="flex items-center gap-1.5 text-xs font-semibold">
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
        <p className="px-1 text-[11px] text-on-surface-variant">
          {summary.length} de {topics.length} temas con apuntes · {annexes.length} {annexes.length === 1 ? 'anexo' : 'anexos'}
        </p>
      </div>

      <div className="flex-1 space-y-3 overflow-y-auto p-2">
        {!searching && !onlyNotes && recent.length > 0 && (
          <div>
            <p className="px-2 pb-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Recientes</p>
            {recent.map((t) => (
              <TopicItem key={`r-${t.topic_id}`} topic={t} note={noteByTopic.get(Number(t.topic_id))} active={false} onSelect={() => onSelect({ kind: 'topic', id: Number(t.topic_id) })} />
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
              {!isCollapsed && list.map((t) => {
                const topicId = Number(t.topic_id)
                return (
                  <div key={t.topic_id}>
                    <TopicItem
                      topic={t}
                      note={noteByTopic.get(topicId)}
                      active={same(selected, 'topic', topicId)}
                      onSelect={() => onSelect({ kind: 'topic', id: topicId })}
                      onAddAnnex={() => onCreateAnnex(topicId)}
                    />
                    {(annexesByTopic.get(topicId) ?? []).filter((a) => !searching || annexMatches(a) || topicMatches(t, query)).map((a) => (
                      <AnnexItem key={a.id} annex={a} nested active={same(selected, 'annex', a.id)} onSelect={() => onSelect({ kind: 'annex', id: a.id })} />
                    ))}
                  </div>
                )
              })}
            </div>
          )
        })}

        {shownLoose.length > 0 && (
          <div>
            <p className="px-2 pb-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Anexos sueltos</p>
            {shownLoose.map((a) => (
              <AnnexItem key={a.id} annex={a} nested={false} active={same(selected, 'annex', a.id)} onSelect={() => onSelect({ kind: 'annex', id: a.id })} />
            ))}
          </div>
        )}

        {searching && onlyInContent.length > 0 && (
          <div>
            <p className="px-2 pb-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Encontrado dentro del texto</p>
            {onlyInContent.map((hit) => {
              const topic = hit.kind === 'topic' ? topicById.get(hit.id) : null
              const annex = hit.kind === 'annex' ? annexById.get(hit.id) : null
              if (!topic && !annex) return null
              return (
                <button key={`${hit.kind}${hit.id}`} type="button" onClick={() => onSelect({ kind: hit.kind, id: hit.id })} className="block w-full rounded-lg px-2 py-1.5 text-left hover:bg-surface-container">
                  <span className="block text-[13px] font-medium text-on-surface">{topic ? `T${topic.topic_number} · ${topic.title}` : `Anexo · ${annex?.title}`}</span>
                  <span className="mt-0.5 line-clamp-2 text-xs text-on-surface-variant">{hit.snippet}</span>
                  <span className="text-[10px] text-on-surface-variant/70">{relativeTime(hit.updated_at)}</span>
                </button>
              )
            })}
          </div>
        )}

        {searching && groups.length === 0 && shownLoose.length === 0 && onlyInContent.length === 0 && (
          <p className="px-3 py-6 text-center text-sm text-on-surface-variant">{isFetching ? 'Buscando…' : 'Nada coincide con tu búsqueda.'}</p>
        )}
        {!searching && groups.length === 0 && shownLoose.length === 0 && (
          <p className="px-3 py-6 text-center text-sm text-on-surface-variant">Aún no has escrito apuntes. Elige un tema y empieza.</p>
        )}
      </div>
    </div>
  )
}
