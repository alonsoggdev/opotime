import { useEffect, useMemo, useRef, useState } from 'react'
import { EditorContent, useEditor } from '@tiptap/react'
import type { AnnexSummary, NoteLinkAttrs, NoteRef, NoteSummary, UserTopic } from '../../types'
import { buildReadOnlyExtensions } from './extensions'
import { buildAnchor } from './noteAnchors'
import { describeRef, useNoteDoc } from './noteRefs'
import { topicMatches } from './noteUtils'
import './notes.css'

interface Selection {
  from: number
  to: number
}

// Paso 2: el documento de destino en solo lectura; se selecciona la frase o palabra a la que enlazar
function DestinationReader({ dest, topics, annexes, sourceText, onBack, onClose, onPick }: {
  dest: NoteRef
  topics: UserTopic[]
  annexes: AnnexSummary[]
  sourceText: string
  onBack: () => void
  onClose: () => void
  onPick: (attrs: NoteLinkAttrs) => void
}) {
  const { data: content, isLoading, isError } = useNoteDoc(dest)
  const info = describeRef(dest, topics, annexes)
  const extensions = useMemo(() => buildReadOnlyExtensions(), [])
  const editor = useEditor({ extensions, editable: false, content: content ?? { type: 'doc', content: [{ type: 'paragraph' }] } }, [content])
  const containerRef = useRef<HTMLDivElement>(null)
  const [selection, setSelection] = useState<Selection | null>(null)

  // La selección se lee del navegador: un editor de solo lectura no la sigue por sí mismo
  useEffect(() => {
    if (!editor) return
    const onChange = () => {
      const sel = window.getSelection()
      const container = containerRef.current
      if (!sel || sel.rangeCount === 0 || sel.isCollapsed || !container) { setSelection(null); return }
      const range = sel.getRangeAt(0)
      if (!container.contains(range.commonAncestorContainer)) { setSelection(null); return }
      try {
        const from = editor.view.posAtDOM(range.startContainer, range.startOffset)
        const to = editor.view.posAtDOM(range.endContainer, range.endOffset)
        setSelection(to > from ? { from, to } : null)
      } catch {
        setSelection(null)
      }
    }
    document.addEventListener('selectionchange', onChange)
    return () => document.removeEventListener('selectionchange', onChange)
  }, [editor])

  const anchor = useMemo(
    () => (editor && selection ? buildAnchor(editor.state.doc, selection.from, selection.to) : null),
    [editor, selection],
  )

  const empty = !content || (content.content ?? []).every((n) => n.type === 'paragraph' && !n.content?.length)

  return (
    <>
      <div className="border-b border-outline-variant/40 px-5 py-3">
        <button type="button" onClick={onBack} className="mb-1 flex items-center gap-1 text-xs font-semibold text-primary hover:underline">
          <span className="material-symbols-outlined text-[16px]">arrow_back</span>
          Elegir otro destino
        </button>
        <p className="text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">{info.eyebrow}</p>
        <h2 className="font-headline text-base font-extrabold text-on-surface">{info.title}</h2>
        <p className="mt-1 text-sm text-on-surface-variant">
          Selecciona la frase o palabra de este texto a la que quieres enlazar <strong className="text-on-surface">«{sourceText.length > 60 ? `${sourceText.slice(0, 60)}…` : sourceText}»</strong>.
        </p>
      </div>

      <div ref={containerRef} className="note-editor note-picker-reader min-h-0 flex-1 overflow-y-auto px-6 py-4">
        {isLoading && <p className="py-6 text-center text-sm text-on-surface-variant">Cargando…</p>}
        {isError && <p className="py-6 text-center text-sm text-error">No se pudo cargar este documento.</p>}
        {!isLoading && !isError && empty && (
          <p className="py-6 text-center text-sm text-on-surface-variant">Todavía no hay nada escrito aquí. Puedes enlazar al documento entero.</p>
        )}
        {!isLoading && !isError && !empty && <EditorContent editor={editor} />}
      </div>

      <div className="flex flex-wrap items-center gap-2 border-t border-outline-variant/40 px-5 py-3">
        <p className="min-w-0 flex-1 truncate text-sm text-on-surface-variant">
          {anchor ? <>Texto elegido: <strong className="text-on-surface">«{anchor.quote.replace(/\n/g, ' ')}»</strong></> : 'Selecciona un texto con el ratón o el dedo.'}
        </p>
        <button type="button" onClick={onClose} className="rounded-lg px-3 py-2 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high">
          Cancelar
        </button>
        <button
          type="button"
          onClick={() => onPick({ kind: dest.kind, id: dest.id, quote: '', prefix: '', suffix: '' })}
          className="rounded-lg border border-outline-variant px-3 py-2 text-sm font-semibold text-on-surface hover:bg-surface-container-high"
        >
          Enlazar al documento
        </button>
        <button
          type="button"
          disabled={!anchor}
          onClick={() => anchor && onPick({ kind: dest.kind, id: dest.id, ...anchor })}
          className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:opacity-90 disabled:opacity-40"
        >
          Enlazar a este texto
        </button>
      </div>
    </>
  )
}

// Diálogo para enlazar el texto seleccionado con una frase o palabra de otro tema o anexo
export function NoteLinkPicker({ topics, annexes, notes, current, sourceText, onPick, onClose }: {
  topics: UserTopic[]
  annexes: AnnexSummary[]
  notes: NoteSummary[]
  // Documento que se está editando (se puede enlazar dentro del mismo)
  current: NoteRef
  sourceText: string
  onPick: (attrs: NoteLinkAttrs) => void
  onClose: () => void
}) {
  const [dest, setDest] = useState<NoteRef | null>(null)
  const [query, setQuery] = useState('')

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose])

  const withNote = useMemo(() => new Set(notes.map((n) => n.topic_id)), [notes])
  const q = query.trim().toLowerCase()
  const topicList = topics.filter((t) => topicMatches(t, query))
  const annexList = annexes.filter((a) => !q || a.title.toLowerCase().includes(q))

  return (
    <div className="fixed inset-0 z-[72] flex items-center justify-center bg-black/40 p-3 sm:p-6" onMouseDown={onClose}>
      <div className="flex h-[min(42rem,88vh)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-surface-container-lowest shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        {dest ? (
          <DestinationReader dest={dest} topics={topics} annexes={annexes} sourceText={sourceText} onBack={() => setDest(null)} onClose={onClose} onPick={onPick} />
        ) : (
          <>
            <div className="border-b border-outline-variant/40 px-5 py-3">
              <div className="flex items-center justify-between">
                <h2 className="font-headline text-base font-extrabold text-on-surface">Enlazar a otro apunte</h2>
                <button type="button" onClick={onClose} aria-label="Cerrar" className="rounded-lg p-1 text-on-surface-variant hover:bg-surface-container-high">
                  <span className="material-symbols-outlined">close</span>
                </button>
              </div>
              <p className="mt-0.5 text-sm text-on-surface-variant">
                Elige el tema o anexo donde está <strong className="text-on-surface">lo que quieres enlazar a «{sourceText.length > 50 ? `${sourceText.slice(0, 50)}…` : sourceText}»</strong>.
              </p>
              <input
                autoFocus
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Buscar tema o anexo…"
                className="mt-3 w-full rounded-lg border border-outline-variant bg-surface px-3 py-2 text-sm outline-none focus:border-primary"
              />
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto p-2">
              {annexList.length > 0 && (
                <>
                  <p className="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Anexos</p>
                  {annexList.map((a) => (
                    <button key={`a${a.id}`} type="button" onClick={() => setDest({ kind: 'annex', id: a.id })} className="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-surface-container">
                      <span className="material-symbols-outlined text-[20px] text-primary">menu_book</span>
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-semibold text-on-surface">{a.title}{current.kind === 'annex' && current.id === a.id ? ' (este documento)' : ''}</span>
                        <span className="block truncate text-xs text-on-surface-variant">{describeRef({ kind: 'annex', id: a.id }, topics, annexes).eyebrow} · {a.word_count} palabras</span>
                      </span>
                    </button>
                  ))}
                </>
              )}
              {topicList.length > 0 && (
                <>
                  <p className="px-3 pb-1 pt-3 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Temas</p>
                  {topicList.map((t) => (
                    <button key={`t${t.topic_id}`} type="button" onClick={() => setDest({ kind: 'topic', id: Number(t.topic_id) })} className="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-surface-container">
                      <span className="material-symbols-outlined text-[20px] text-on-surface-variant">{withNote.has(Number(t.topic_id)) ? 'description' : 'article'}</span>
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-semibold text-on-surface">
                          Tema {t.topic_number}: {t.title}{current.kind === 'topic' && current.id === Number(t.topic_id) ? ' (este documento)' : ''}
                        </span>
                        <span className="block truncate text-xs text-on-surface-variant">{t.category ?? 'Sin bloque'}</span>
                      </span>
                    </button>
                  ))}
                </>
              )}
              {annexList.length === 0 && topicList.length === 0 && <p className="px-3 py-8 text-center text-sm text-on-surface-variant">No se encontró nada.</p>}
            </div>
          </>
        )}
      </div>
    </div>
  )
}
