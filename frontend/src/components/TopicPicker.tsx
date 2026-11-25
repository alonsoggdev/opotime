import { useEffect, useMemo, useRef } from 'react'
import type { ReactNode } from 'react'
import type { UserTopic } from '../types'

// Selector de temas para los simulacros: todos de golpe, uno a uno o por bloques enteros.
// Los IDs se manejan como number (la API los devuelve como string).

interface Group {
  id: number | null
  name: string
  topicIds: number[]
  topics: UserTopic[]
}

function TriCheckbox({ checked, indeterminate, onChange }: { checked: boolean; indeterminate: boolean; onChange: () => void }) {
  const ref = useRef<HTMLInputElement>(null)
  useEffect(() => {
    if (ref.current) ref.current.indeterminate = indeterminate
  }, [indeterminate])
  return <input ref={ref} type="checkbox" checked={checked} onChange={onChange} className="w-4 h-4 accent-primary shrink-0" />
}

export function TopicPicker({
  topics,
  selected,
  onChange,
  renderMeta,
  extra,
}: {
  topics: UserTopic[]
  selected: Set<number>
  onChange: (selected: Set<number>) => void
  // Info adicional a la derecha de cada tema (nº de preguntas, dominado...)
  renderMeta?: (topic: UserTopic) => ReactNode
  // Fila adicional al final de la lista (p. ej. "Preguntas sin clasificar")
  extra?: ReactNode
}) {
  const groups = useMemo<Group[]>(() => {
    const map = new Map<number | null, Group>()
    for (const t of topics) {
      const id = t.category_id ? Number(t.category_id) : null
      if (!map.has(id)) map.set(id, { id, name: t.category ?? 'Sin bloque', topicIds: [], topics: [] })
      const g = map.get(id)!
      g.topicIds.push(Number(t.topic_id))
      g.topics.push(t)
    }
    // Bloques por nombre; los temas sin bloque al final
    return [...map.values()].sort((a, b) => {
      if (a.id === null) return 1
      if (b.id === null) return -1
      return a.name.localeCompare(b.name)
    })
  }, [topics])

  const allIds = useMemo(() => topics.map((t) => Number(t.topic_id)), [topics])
  const allSelected = allIds.length > 0 && allIds.every((id) => selected.has(id))
  const hasBlocks = groups.some((g) => g.id !== null)

  function toggleTopic(id: number) {
    const next = new Set(selected)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    onChange(next)
  }

  function toggleGroup(group: Group) {
    const next = new Set(selected)
    const full = group.topicIds.every((id) => next.has(id))
    group.topicIds.forEach((id) => (full ? next.delete(id) : next.add(id)))
    onChange(next)
  }

  function renderTopic(t: UserTopic, indented: boolean) {
    const id = Number(t.topic_id)
    return (
      <label
        key={id}
        className={`flex items-center gap-3 ${indented ? 'pl-9' : 'pl-4'} pr-4 py-2.5 cursor-pointer hover:bg-surface-container-low active:bg-surface-container transition-colors select-none`}
      >
        <input type="checkbox" checked={selected.has(id)} onChange={() => toggleTopic(id)} className="w-4 h-4 accent-primary shrink-0" />
        <span className="text-xs font-black text-primary/50 w-6 shrink-0">{t.topic_number}</span>
        <span className="text-sm text-on-surface truncate flex-1">{t.title}</span>
        {renderMeta?.(t)}
      </label>
    )
  }

  return (
    <div className="space-y-3">
      <div className="flex items-center justify-between gap-3">
        <p className="text-sm font-semibold text-on-surface">
          Temas <span className="text-on-surface-variant font-normal">({selected.size} de {allIds.length})</span>
        </p>
        <button
          type="button"
          onClick={() => onChange(allSelected ? new Set() : new Set(allIds))}
          className="text-sm font-semibold text-primary hover:underline"
        >
          {allSelected ? 'Quitar todos' : 'Seleccionar todos'}
        </button>
      </div>

      {/* Atajos por bloque */}
      {hasBlocks && (
        <div className="flex flex-wrap gap-2">
          {groups.filter((g) => g.id !== null).map((g) => {
            const count = g.topicIds.filter((id) => selected.has(id)).length
            const full = count === g.topicIds.length
            return (
              <button
                key={g.id}
                type="button"
                onClick={() => toggleGroup(g)}
                className={`px-3 py-1.5 rounded-lg text-sm font-semibold transition-all active:scale-[0.97] ${
                  full
                    ? 'bg-primary text-on-primary'
                    : count > 0
                      ? 'bg-primary/15 text-primary'
                      : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                }`}
              >
                {g.name}
                <span className="ml-1.5 text-xs opacity-75">{count}/{g.topicIds.length}</span>
              </button>
            )
          })}
        </div>
      )}

      <div className="max-h-80 overflow-y-auto rounded-xl border border-outline-variant/50 divide-y divide-outline-variant/30">
        {hasBlocks
          ? groups.map((g) => {
              const count = g.topicIds.filter((id) => selected.has(id)).length
              return (
                <div key={g.id ?? 'none'} className="divide-y divide-outline-variant/20">
                  <label className="flex items-center gap-3 px-4 py-2 bg-surface-container-low/70 cursor-pointer select-none sticky top-0 z-[1]">
                    <TriCheckbox
                      checked={count === g.topicIds.length}
                      indeterminate={count > 0 && count < g.topicIds.length}
                      onChange={() => toggleGroup(g)}
                    />
                    <span className="text-xs font-bold uppercase tracking-wide text-on-surface-variant flex-1 truncate">{g.name}</span>
                    <span className="text-xs text-on-surface-variant shrink-0">{count}/{g.topicIds.length}</span>
                  </label>
                  {g.topics.map((t) => renderTopic(t, true))}
                </div>
              )
            })
          : topics.map((t) => renderTopic(t, false))}
        {extra}
      </div>
    </div>
  )
}
