import { useEffect, useMemo, useRef } from 'react'
import { EditorContent, useEditor } from '@tiptap/react'
import { autoUpdate, computePosition, flip, offset, shift } from '@floating-ui/dom'
import type { AnnexSummary, NoteLinkAttrs, NoteRef, UserTopic } from '../../types'
import { buildReadOnlyExtensions } from './extensions'
import { findQuote, sliceContext } from './noteAnchors'
import { describeRef, useNoteDoc, useProseDoc } from './noteRefs'

const HIGHLIGHT = '#fde68a'

// Fragmento de solo lectura con el texto enlazado resaltado
function PreviewBody({ attrs, topics, annexes }: { attrs: NoteLinkAttrs; topics: UserTopic[]; annexes: AnnexSummary[] }) {
  const ref: NoteRef = { kind: attrs.kind, id: attrs.id }
  const { data: content, isLoading, isError } = useNoteDoc(ref)
  const prose = useProseDoc(content)
  const info = describeRef(ref, topics, annexes)

  const view = useMemo(() => {
    if (!prose) return null
    const range = findQuote(prose, attrs)
    return { range, ...sliceContext(prose, range) }
  }, [prose, attrs])

  const extensions = useMemo(() => buildReadOnlyExtensions(), [])
  const editor = useEditor({ extensions, editable: false, content: view?.doc ?? { type: 'doc', content: [{ type: 'paragraph' }] } }, [view])

  // Resalta la cita dentro del fragmento ya cargado
  useEffect(() => {
    if (!editor || !view?.range) return
    const range = findQuote(editor.state.doc, attrs)
    if (range) editor.chain().setTextSelection(range).setHighlight({ color: HIGHLIGHT }).setTextSelection(range.from).run()
  }, [editor, view, attrs])

  if (isLoading) {
    return (
      <div className="animate-pulse space-y-2 p-4">
        <div className="h-3 w-2/3 rounded bg-surface-container-high" />
        <div className="h-3 w-full rounded bg-surface-container" />
        <div className="h-3 w-5/6 rounded bg-surface-container" />
      </div>
    )
  }

  if (isError || content === undefined) {
    return <p className="p-4 text-sm text-error">No se pudo cargar «{info.title}».</p>
  }

  const empty = !content || (content.content ?? []).every((n) => !n.content?.length && n.type === 'paragraph')

  return (
    <div className="note-editor">
      {view?.crumb && <p className="px-4 pt-3 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">En «{view.crumb}»</p>}
      {attrs.quote && !view?.range && !empty && (
        <p className="mx-4 mt-3 rounded-lg bg-tertiary-fixed/60 px-3 py-2 text-xs text-on-tertiary-fixed-variant">
          El texto exacto ya no está en el documento (se habrá editado). Aquí tienes su inicio.
        </p>
      )}
      <div className="note-preview-body px-4 py-2">
        {empty ? <p className="py-2 text-sm text-on-surface-variant">Todavía no hay nada escrito aquí.</p> : <EditorContent editor={editor} />}
      </div>
    </div>
  )
}

// Ventana flotante con el texto al que apunta un enlace entre apuntes (como el diccionario de un Kindle)
export function NoteLinkPreview({ attrs, anchor, topics, annexes, canEdit, onOpen, onRemove, onClose, onEnter, onLeave }: {
  attrs: NoteLinkAttrs
  anchor: HTMLElement
  topics: UserTopic[]
  annexes: AnnexSummary[]
  canEdit: boolean
  onOpen: () => void
  onRemove: () => void
  onClose: () => void
  onEnter: () => void
  onLeave: () => void
}) {
  const panelRef = useRef<HTMLDivElement>(null)
  const info = describeRef({ kind: attrs.kind, id: attrs.id }, topics, annexes)

  // Se coloca junto al enlace y lo sigue si la página se desplaza
  useEffect(() => {
    const panel = panelRef.current
    if (!panel) return
    const update = () => {
      void computePosition(anchor, panel, {
        placement: 'bottom-start',
        strategy: 'fixed',
        middleware: [offset(8), flip({ padding: 12 }), shift({ padding: 12 })],
      }).then(({ x, y }) => Object.assign(panel.style, { left: `${x}px`, top: `${y}px` }))
    }
    return autoUpdate(anchor, panel, update, { animationFrame: false })
  }, [anchor])

  useEffect(() => {
    const onDown = (e: MouseEvent) => {
      const target = e.target as Node
      if (!panelRef.current?.contains(target) && !anchor.contains(target)) onClose()
    }
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('mousedown', onDown)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onDown)
      document.removeEventListener('keydown', onKey)
    }
  }, [anchor, onClose])

  return (
    <div
      ref={panelRef}
      role="dialog"
      aria-label={`Vista previa de ${info.title}`}
      className="fixed left-0 top-0 z-[68] flex max-h-[min(24rem,70vh)] w-[min(26rem,calc(100vw-1.5rem))] flex-col overflow-hidden rounded-2xl border border-outline-variant/60 bg-surface-container-lowest shadow-2xl"
      onMouseEnter={onEnter}
      onMouseLeave={onLeave}
    >
      <div className="flex items-start gap-2.5 border-b border-outline-variant/40 bg-surface-container-lowest px-4 py-2.5">
        <span className="material-symbols-outlined mt-0.5 text-[20px] text-primary">{info.icon}</span>
        <div className="min-w-0 flex-1">
          <p className="text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">{info.eyebrow}</p>
          <p className="truncate text-sm font-semibold text-on-surface">{info.title}</p>
        </div>
        <button type="button" onClick={onClose} aria-label="Cerrar" className="rounded-lg p-1 text-on-surface-variant hover:bg-surface-container-high">
          <span className="material-symbols-outlined text-[18px]">close</span>
        </button>
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto">
        <PreviewBody attrs={attrs} topics={topics} annexes={annexes} />
      </div>

      <div className="flex items-center gap-2 border-t border-outline-variant/40 bg-surface-container-lowest px-3 py-2">
        <button type="button" onClick={onOpen} className="flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-on-primary hover:opacity-90">
          <span className="material-symbols-outlined text-[18px]">open_in_new</span>
          Abrir
        </button>
        {canEdit && (
          <button type="button" onClick={onRemove} className="ml-auto rounded-lg px-2.5 py-1.5 text-sm font-semibold text-error hover:bg-error-container/50">
            Quitar enlace
          </button>
        )}
      </div>
    </div>
  )
}
