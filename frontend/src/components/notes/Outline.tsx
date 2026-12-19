import { useEffect, useRef, useState } from 'react'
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

// Primer antepasado con scroll propio (o null si el que se desplaza es la ventana)
function scrollParent(el: HTMLElement): HTMLElement | null {
  for (let node = el.parentElement; node; node = node.parentElement) {
    const { overflowY } = getComputedStyle(node)
    if ((overflowY === 'auto' || overflowY === 'scroll') && node.scrollHeight > node.clientHeight) return node
  }
  return null
}

// Margen bajo el borde superior de la zona visible a partir del cual un título cuenta como "pasado"
const SPY_OFFSET = 96

// Índice del título que se está leyendo según el scroll: el último cuyo borde superior ya ha pasado
// por arriba de la zona visible. Al llegar al final del documento se marca el último título visible.
function headingAtScroll(editor: Editor, headings: Heading[]): number {
  const { view } = editor
  if (headings.length === 0 || !view.dom.isConnected) return -1
  const container = scrollParent(view.dom)
  const top = container ? container.getBoundingClientRect().top : 0
  const bottom = container ? container.getBoundingClientRect().bottom : window.innerHeight
  const atEnd = container
    ? container.scrollTop + container.clientHeight >= container.scrollHeight - 4
    : window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 4

  let active = -1
  headings.forEach((h, i) => {
    const dom = view.nodeDOM(h.pos)
    if (!(dom instanceof HTMLElement)) return
    const y = dom.getBoundingClientRect().top
    if (y <= top + SPY_OFFSET || (atEnd && y < bottom)) active = i
  })
  // Antes del primer título (al principio del documento) se marca el primero
  return active === -1 ? 0 : active
}

// Índice lateral con los títulos del documento; el activo sigue al scroll y al cursor
export function Outline({ editor }: { editor: Editor }) {
  const [headings, setHeadings] = useState<Heading[]>(() => collect(editor))
  // El activo lo decide lo último que haya pasado: mover el cursor o hacer scroll
  const [active, setActive] = useState(-1)
  const headingsRef = useRef(headings)
  // Tras pulsar un título del índice se ignora el scroll suave que provoca (hasta que se para), para no marcar otro por el camino
  const locked = useRef(false)
  const unlockTimer = useRef<number | undefined>(undefined)

  useEffect(() => {
    headingsRef.current = headings
  }, [headings])

  useEffect(() => {
    let timer: number | undefined
    let frame = 0
    const refresh = () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => setHeadings(collect(editor)), 250)
    }
    const fromCursor = () => {
      const cursor = editor.state.selection.from
      setActive(headingsRef.current.reduce((acc, h, i) => (h.pos <= cursor ? i : acc), -1))
    }
    const onScroll = () => {
      // Mientras dura el scroll suave de un clic en el índice, el activo es el título pulsado
      if (locked.current) {
        window.clearTimeout(unlockTimer.current)
        unlockTimer.current = window.setTimeout(() => { locked.current = false }, 150)
        return
      }
      if (frame) return
      frame = window.requestAnimationFrame(() => {
        frame = 0
        setActive(headingAtScroll(editor, headingsRef.current))
      })
    }
    editor.on('update', refresh)
    editor.on('selectionUpdate', fromCursor)
    // En fase de captura para enterarse del scroll de cualquier contenedor, sea cual sea el que se desplaza
    document.addEventListener('scroll', onScroll, { capture: true, passive: true })
    return () => {
      window.clearTimeout(timer)
      window.cancelAnimationFrame(frame)
      editor.off('update', refresh)
      editor.off('selectionUpdate', fromCursor)
      document.removeEventListener('scroll', onScroll, { capture: true })
      window.clearTimeout(unlockTimer.current)
    }
  }, [editor])

  // Al abrir los apuntes, el activo es el de la posición de scroll actual
  useEffect(() => {
    const frame = window.requestAnimationFrame(() => setActive(headingAtScroll(editor, headingsRef.current)))
    return () => window.cancelAnimationFrame(frame)
  }, [editor])

  function go(h: Heading) {
    const { state, view } = editor
    locked.current = true
    window.clearTimeout(unlockTimer.current)
    unlockTimer.current = window.setTimeout(() => { locked.current = false }, 800)
    setActive(headings.indexOf(h))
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
