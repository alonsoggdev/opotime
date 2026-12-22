import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react'
import type { SuggestionProps } from '@tiptap/suggestion'
import type { SuggestionListHandle } from './suggestionPopup'

export interface MentionItem {
  // Tema: «12»; anexo: «a12»
  id: string
  label: string
  // Bloque del tema, como pista
  hint: string | null
  hasNote: boolean
  kind: 'topic' | 'annex'
}

export const MentionMenu = forwardRef<SuggestionListHandle, SuggestionProps<MentionItem, { id: string; label: string }>>(
  function MentionMenu({ items, command }, ref) {
    const [index, setIndex] = useState(0)
    const [prevItems, setPrevItems] = useState(items)
    const listRef = useRef<HTMLDivElement>(null)

    if (prevItems !== items) {
      setPrevItems(items)
      setIndex(0)
    }

    useEffect(() => {
      listRef.current?.querySelector<HTMLElement>(`[data-index="${index}"]`)?.scrollIntoView({ block: 'nearest' })
    }, [index])

    function pick(item: MentionItem) {
      command({ id: item.id, label: item.label })
    }

    useImperativeHandle(ref, () => ({
      onKeyDown: (event) => {
        if (items.length === 0) return false
        if (event.key === 'ArrowDown') { setIndex((i) => (i + 1) % items.length); return true }
        if (event.key === 'ArrowUp') { setIndex((i) => (i - 1 + items.length) % items.length); return true }
        if (event.key === 'Enter' || event.key === 'Tab') { pick(items[index]); return true }
        return false
      },
    }), [items, index]) // eslint-disable-line react-hooks/exhaustive-deps

    return (
      <div
        ref={listRef}
        className="max-h-72 w-80 overflow-y-auto rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl"
        onMouseDown={(e) => e.preventDefault()}
      >
        <p className="px-2 pb-1 pt-1.5 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Enlazar un tema o anexo</p>
        {items.length === 0 && <p className="px-2 py-2 text-sm text-on-surface-variant">Nada coincide</p>}
        {items.map((item, i) => (
          <button
            key={item.id}
            type="button"
            data-index={i}
            onClick={() => pick(item)}
            onMouseMove={() => setIndex(i)}
            className={`flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left ${i === index ? 'bg-primary-fixed/60' : ''}`}
          >
            <span className="material-symbols-outlined text-[18px] text-on-surface-variant">
              {item.kind === 'annex' ? 'menu_book' : item.hasNote ? 'description' : 'article'}
            </span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-semibold text-on-surface">{item.label}</span>
              {item.hint && <span className="block truncate text-xs text-on-surface-variant">{item.hint}</span>}
            </span>
          </button>
        ))}
      </div>
    )
  },
)
