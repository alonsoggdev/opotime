import { useEffect, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { Selection } from '@tiptap/pm/state'

interface Heading {
  level: number
  text: string
  pos: number
  failures?: boolean
}

function collect(editor: Editor): Heading[] {
  const out: Heading[] = []
  editor.state.doc.descendants((node, pos, parent) => {
    if (node.type.name === 'heading' && node.textContent.trim()) {
      out.push({ level: node.attrs.level as number, text: node.textContent.trim(), pos })
    }
    // El título de un título desplegable también cuenta (con el nivel de su contenedor)
    if (node.type.name === 'toggleHeadingSummary' && node.textContent.trim()) {
      out.push({ level: (parent?.attrs.level as number | undefined) ?? 1, text: node.textContent.trim(), pos })
    }
    // Se baja a los títulos desplegables y a sus hijos; el resto de bloques no tiene títulos dentro
    return ['doc', 'toggleHeading', 'toggleHeadingContent'].includes(node.type.name)
  })
  return out
}

// Índice lateral con los títulos del documento; el activo sigue al cursor
export function Outline({ editor }: { editor: Editor }) {
  const [headings, setHeadings] = useState<Heading[]>(() => collect(editor))
  const [cursor, setCursor] = useState(0)

  useEffect(() => {
    let timer: number | undefined
    const refresh = () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => setHeadings(collect(editor)), 250)
    }
    const onSelection = () => setCursor(editor.state.selection.from)
    editor.on('update', refresh)
    editor.on('selectionUpdate', onSelection)
    return () => {
      window.clearTimeout(timer)
      editor.off('update', refresh)
      editor.off('selectionUpdate', onSelection)
    }
  }, [editor])

  const active = headings.reduce((acc, h, i) => (h.pos <= cursor ? i : acc), -1)

  function go(h: Heading) {
    const { state, view } = editor
    const tr = state.tr.setSelection(Selection.near(state.doc.resolve(h.pos + 1)))
    view.dispatch(tr)
    const dom = view.nodeDOM(h.pos)
    if (dom instanceof HTMLElement) dom.scrollIntoView({ behavior: 'smooth', block: 'start' })
    view.focus()
  }

  if (headings.length === 0) {
    return (
      <p className="px-1 text-xs leading-relaxed text-on-surface-variant">
        Aquí aparecerá el índice cuando añadas títulos con <kbd className="rounded bg-surface-container px-1">/</kbd> o <kbd className="rounded bg-surface-container px-1">#</kbd>.
      </p>
    )
  }

  return (
    <nav className="space-y-0.5">
      {headings.map((h, i) => (
        <button
          key={`${h.pos}-${i}`}
          type="button"
          onClick={() => go(h)}
          title={h.text}
          className={`block w-full truncate rounded-md py-1 pr-2 text-left text-[13px] transition-colors ${i === active ? 'bg-primary-fixed/60 font-semibold text-primary' : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface'}`}
          style={{ paddingLeft: `${0.5 + (h.level - 1) * 0.75}rem` }}
        >
          {h.text}
        </button>
      ))}
    </nav>
  )
}
