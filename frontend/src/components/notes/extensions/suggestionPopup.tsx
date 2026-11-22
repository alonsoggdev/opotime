import { ReactRenderer } from '@tiptap/react'
import type { SuggestionKeyDownProps, SuggestionProps } from '@tiptap/suggestion'
import { computePosition, flip, offset, shift } from '@floating-ui/dom'
import type { ComponentType, RefAttributes } from 'react'

export interface SuggestionListHandle {
  onKeyDown: (event: KeyboardEvent) => boolean
}

// Muestra un componente de React flotando bajo el cursor mientras dura una sugerencia ("/" o "@").
// El componente recibe las props de la sugerencia (items, command…) y expone onKeyDown por ref.
export function createSuggestionRenderer<TItem, TSelected>(
  List: ComponentType<SuggestionProps<TItem, TSelected> & RefAttributes<SuggestionListHandle>>,
) {
  return () => {
    let renderer: ReactRenderer<SuggestionListHandle, SuggestionProps<TItem, TSelected>> | null = null
    let host: HTMLDivElement | null = null

    function place(props: SuggestionProps<TItem, TSelected>) {
      if (!host || !props.clientRect) return
      const rect = props.clientRect()
      if (!rect) return
      void computePosition({ getBoundingClientRect: () => rect }, host, {
        placement: 'bottom-start',
        strategy: 'fixed',
        middleware: [offset(6), flip({ padding: 12 }), shift({ padding: 8 })],
      }).then(({ x, y }) => {
        if (host) Object.assign(host.style, { left: `${x}px`, top: `${y}px` })
      })
    }

    return {
      onStart: (props: SuggestionProps<TItem, TSelected>) => {
        renderer = new ReactRenderer(List, { props, editor: props.editor })
        host = document.createElement('div')
        host.style.cssText = 'position:fixed;left:0;top:0;z-index:60;'
        host.appendChild(renderer.element)
        document.body.appendChild(host)
        place(props)
      },
      onUpdate: (props: SuggestionProps<TItem, TSelected>) => {
        renderer?.updateProps(props)
        place(props)
      },
      onKeyDown: (props: SuggestionKeyDownProps) => {
        if (props.event.key === 'Escape') return false
        return renderer?.ref?.onKeyDown(props.event) ?? false
      },
      onExit: () => {
        renderer?.destroy()
        host?.remove()
        renderer = null
        host = null
      },
    }
  }
}
