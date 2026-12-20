import { useState, useRef, useEffect } from 'react'
import { useTopicCategories, useCreateTopicCategory } from '../hooks/useTopicCategories'
import type { TopicCategory } from '../types'

interface Props {
  value: number | null
  onChange: (id: number | null, name: string | null) => void
  placeholder?: string
  className?: string
  size?: 'sm' | 'md'
  // Nombre a mostrar cuando el bloque aún no existe (lo crea el backend al guardar)
  fallbackName?: string
}

export function BlockSelect({ value, onChange, placeholder = 'Bloque (opcional)', className = '', size = 'md', fallbackName }: Props) {
  const { data: categories = [], isLoading } = useTopicCategories()
  const createMutation = useCreateTopicCategory()

  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const inputRef = useRef<HTMLInputElement>(null)
  const containerRef = useRef<HTMLDivElement>(null)

  const selected = categories.find((c) => c.id === value) ?? null

  // Display the selected name or the query
  const shownName = selected?.name ?? (fallbackName || null)
  const displayValue = open ? query : (selected?.name ?? '')

  // Al abrir, la búsqueda empieza con el bloque elegido (seleccionado para escribir encima)
  function openMenu() {
    if (open) return
    setQuery(shownName ?? '')
    setOpen(true)
  }

  useEffect(() => {
    if (open) setTimeout(() => inputRef.current?.select(), 0)
  }, [open])

  // Close on outside click
  useEffect(() => {
    function handleClick(e: MouseEvent) {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setOpen(false)
      }
    }
    if (open) document.addEventListener('mousedown', handleClick)
    return () => document.removeEventListener('mousedown', handleClick)
  }, [open])

  const filtered = categories.filter((c) =>
    c.name.toLowerCase().includes(query.toLowerCase())
  )

  const showCreate = query.trim().length >= 1 && !filtered.some((c) => c.name.toLowerCase() === query.trim().toLowerCase())

  function handleSelect(cat: TopicCategory) {
    onChange(cat.id, cat.name)
    setOpen(false)
    setQuery('')
  }

  function handleClear(e: React.MouseEvent) {
    e.stopPropagation()
    onChange(null, null)
    setOpen(false)
    setQuery('')
  }

  function handleCreate() {
    const name = query.trim()
    if (!name) return
    createMutation.mutate(name, {
      onSuccess: ({ category }) => {
        onChange(category.id, category.name)
        setOpen(false)
        setQuery('')
      },
    })
  }

  const inputCls = size === 'sm'
    ? 'w-full px-3 py-1.5 text-xs bg-surface-container border border-outline-variant rounded-lg'
    : 'w-full px-3 py-2 text-sm bg-surface-container border border-outline-variant rounded-xl'

  return (
    <div ref={containerRef} className={`relative ${className}`}>
      <div
        className={`${inputCls} flex items-center gap-2 cursor-text`}
        onClick={openMenu}
      >
        {shownName && !open && (
          <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-primary/10 text-primary text-xs font-semibold shrink-0">
            <span className="material-symbols-outlined text-[11px]" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
            {shownName}
          </span>
        )}
        <input
          ref={inputRef}
          type="text"
          value={displayValue}
          onChange={(e) => { setQuery(e.target.value); if (!open) setOpen(true) }}
          onFocus={openMenu}
          onKeyDown={(e) => {
            if (e.key === 'Escape') { setOpen(false); setQuery('') }
            if (e.key === 'Enter' && showCreate) { e.preventDefault(); handleCreate() }
          }}
          placeholder={shownName ? '' : placeholder}
          className="flex-1 min-w-0 bg-transparent outline-none text-on-surface placeholder:text-outline-variant"
          style={{ fontSize: 'inherit' }}
        />
        <div className="flex items-center gap-1 shrink-0">
          {shownName && (
            <button
              type="button"
              onClick={handleClear}
              className="text-outline-variant hover:text-error transition-colors"
              tabIndex={-1}
            >
              <span className="material-symbols-outlined text-base">close</span>
            </button>
          )}
          <span className={`material-symbols-outlined text-outline-variant text-base transition-transform ${open ? 'rotate-180' : ''}`}>
            expand_more
          </span>
        </div>
      </div>

      {open && (
        <div className="absolute z-50 top-full mt-1 left-0 right-0 bg-surface rounded-xl border border-outline-variant shadow-lg overflow-hidden">
          {isLoading ? (
            <div className="px-4 py-3 text-xs text-outline-variant">Cargando bloques...</div>
          ) : (
            <ul className="max-h-48 overflow-y-auto divide-y divide-outline-variant/20">
              {filtered.map((cat) => (
                <li key={cat.id}>
                  <button
                    type="button"
                    onClick={() => handleSelect(cat)}
                    className={`w-full text-left px-4 py-2.5 flex items-center gap-2 hover:bg-surface-container-low transition-colors text-sm ${cat.id === value ? 'text-primary font-semibold' : 'text-on-surface'}`}
                  >
                    <span className="material-symbols-outlined text-base text-outline-variant" style={{ fontVariationSettings: "'FILL' 1" }}>layers</span>
                    {cat.name}
                    {cat.id === value && <span className="material-symbols-outlined text-sm text-primary ml-auto">check</span>}
                  </button>
                </li>
              ))}
              {filtered.length === 0 && !showCreate && (
                <li className="px-4 py-3 text-xs text-outline-variant">
                  {query ? 'Sin resultados' : 'Aún no hay bloques'}
                </li>
              )}
              {showCreate && (
                <li>
                  <button
                    type="button"
                    onClick={handleCreate}
                    disabled={createMutation.isPending}
                    className="w-full text-left px-4 py-2.5 flex items-center gap-2 hover:bg-primary/5 transition-colors text-sm text-primary font-semibold"
                  >
                    {createMutation.isPending
                      ? <span className="material-symbols-outlined text-base animate-spin">progress_activity</span>
                      : <span className="material-symbols-outlined text-base">add_circle</span>}
                    Crear bloque «{query.trim()}»
                  </button>
                </li>
              )}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}
