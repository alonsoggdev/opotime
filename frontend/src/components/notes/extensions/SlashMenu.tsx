import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react'
import type { SuggestionProps } from '@tiptap/suggestion'
import type { SlashItem } from './slashItems'
import type { SuggestionListHandle } from './suggestionPopup'

export function ItemIcon({ icon, className = '' }: { icon: string; className?: string }) {
  if (icon.startsWith(':')) return <span className={`text-lg leading-none ${className}`}>{icon.slice(1)}</span>
  return <span className={`material-symbols-outlined text-[20px] ${className}`}>{icon}</span>
}

export const SlashMenu = forwardRef<SuggestionListHandle, SuggestionProps<SlashItem, SlashItem>>(
  function SlashMenu({ items, command, query }, ref) {
    const [index, setIndex] = useState(0)
    const [prevItems, setPrevItems] = useState(items)
    const listRef = useRef<HTMLDivElement>(null)

    // Al cambiar la lista (se escribe tras la "/") vuelve a la primera opción
    if (prevItems !== items) {
      setPrevItems(items)
      setIndex(0)
    }

    useEffect(() => {
      listRef.current?.querySelector<HTMLElement>(`[data-index="${index}"]`)?.scrollIntoView({ block: 'nearest' })
    }, [index])

    useImperativeHandle(ref, () => ({
      onKeyDown: (event) => {
        if (items.length === 0) return false
        if (event.key === 'ArrowDown') { setIndex((i) => (i + 1) % items.length); return true }
        if (event.key === 'ArrowUp') { setIndex((i) => (i - 1 + items.length) % items.length); return true }
        if (event.key === 'Enter' || event.key === 'Tab') { command(items[index]); return true }
        return false
      },
    }), [items, index, command])

    if (items.length === 0) {
      // Con espacios en la búsqueda lo más probable es que fuese texto normal con una "/": no se molesta
      if (query.includes(' ')) return null
      return (
        <div className="w-72 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-3 text-sm text-on-surface-variant shadow-xl">
          Sin resultados
        </div>
      )
    }

    return (
      <div
        ref={listRef}
        className="max-h-80 w-72 overflow-y-auto rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl"
        onMouseDown={(e) => e.preventDefault()}
      >
        {items.map((item, i) => {
          const header = items[i - 1]?.group !== item.group ? item.group : null
          return (
            <div key={item.id}>
              {header && (
                <p className="px-2 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">{header}</p>
              )}
              <button
                type="button"
                data-index={i}
                onClick={() => command(item)}
                onMouseMove={() => setIndex(i)}
                className={`flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-left transition-colors ${i === index ? 'bg-primary-fixed/60' : ''}`}
              >
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-outline-variant/50 bg-surface-container-lowest text-on-surface-variant">
                  <ItemIcon icon={item.icon} />
                </span>
                <span className="min-w-0">
                  <span className="block text-sm font-semibold text-on-surface">{item.title}</span>
                  <span className="block truncate text-xs text-on-surface-variant">{item.description}</span>
                </span>
              </button>
            </div>
          )
        })}
      </div>
    )
  },
)
