import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import type { Editor } from '@tiptap/core'
import type { Node as PMNode } from '@tiptap/pm/model'
import { Selection, TextSelection } from '@tiptap/pm/state'
import DragHandle from '@tiptap/extension-drag-handle-react'
import { ColorPalette } from './ColorPalette'
import { TURN_INTO } from './turnInto'
import { deleteBlock, duplicateBlock, moveBlock } from './extensions/blockCommands'
import { MOD } from './noteUtils'

const TURNABLE = new Set(['paragraph', 'heading', 'toggleHeading', 'bulletList', 'orderedList', 'taskList', 'blockquote', 'codeBlock', 'callout'])
const COLORABLE = new Set(['paragraph', 'heading', 'bulletList', 'orderedList', 'taskList', 'blockquote'])

interface Target { node: PMNode; pos: number }

function selectInside(editor: Editor, target: Target) {
  const { state, view } = editor
  view.dispatch(state.tr.setSelection(Selection.near(state.doc.resolve(target.pos + 1))))
}

function selectWholeContent(editor: Editor, target: Target) {
  const { state, view } = editor
  const from = state.doc.resolve(target.pos + 1)
  const to = state.doc.resolve(target.pos + target.node.nodeSize - 1)
  view.dispatch(state.tr.setSelection(TextSelection.between(from, to)))
}

type Panel = 'main' | 'turn' | 'color'

// Asa a la izquierda de cada bloque (como en Notion): "+" para insertar debajo y arrastre / menú
export function BlockHandle({ editor }: { editor: Editor }) {
  const [target, setTarget] = useState<Target | null>(null)
  const targetRef = useRef<Target | null>(null)
  const [menu, setMenu] = useState<{ x: number; y: number; target: Target; panel: Panel } | null>(null)
  const menuRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!menu) return
    function onDown(e: MouseEvent) {
      if (!menuRef.current?.contains(e.target as Element)) setMenu(null)
    }
    function onKey(e: KeyboardEvent) { if (e.key === 'Escape') setMenu(null) }
    document.addEventListener('mousedown', onDown)
    document.addEventListener('keydown', onKey)
    window.addEventListener('scroll', () => setMenu(null), { once: true, capture: true })
    return () => {
      document.removeEventListener('mousedown', onDown)
      document.removeEventListener('keydown', onKey)
    }
  }, [menu])

  function insertBelow() {
    const t = targetRef.current
    if (!t) return
    const after = t.pos + t.node.nodeSize
    // Un párrafo nuevo con "/" abre el menú de bloques justo debajo
    editor.chain().focus().insertContentAt(after, { type: 'paragraph', content: [{ type: 'text', text: '/' }] }).run()
  }

  function openMenu(e: React.MouseEvent<HTMLButtonElement>) {
    const t = targetRef.current
    if (!t) return
    const rect = e.currentTarget.getBoundingClientRect()
    setMenu({ x: rect.left, y: rect.bottom + 6, target: t, panel: 'main' })
  }

  const m = menu
  const nodeName = m?.target.node.type.name ?? ''
  const run = (fn: () => void) => { fn(); setMenu(null) }

  return (
    <>
      <DragHandle
        editor={editor}
        onNodeChange={({ node, pos }) => {
          const next = node ? { node, pos } : null
          targetRef.current = next
          setTarget(next)
        }}
      >
        <div className="note-drag-handle" data-active={target ? 'true' : 'false'}>
          <button type="button" className="is-add" title="Haz clic para añadir un bloque debajo" onClick={insertBelow}>
            <span className="material-symbols-outlined text-[20px]">add</span>
          </button>
          <button type="button" title="Arrastra para mover · clic para abrir el menú" onClick={openMenu}>
            <span className="material-symbols-outlined text-[20px]">drag_indicator</span>
          </button>
        </div>
      </DragHandle>

      {m && createPortal(
        <div
          ref={menuRef}
          className="fixed z-[65]"
          style={{ left: Math.min(m.x, window.innerWidth - 250), top: Math.min(m.y, window.innerHeight - 380) }}
          onMouseDown={(e) => e.preventDefault()}
        >
          {m.panel === 'main' && (
            <div className="w-56 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl">
              {TURNABLE.has(nodeName) && (
                <button type="button" onClick={() => setMenu({ ...m, panel: 'turn' })} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
                  <span className="material-symbols-outlined text-[18px] text-on-surface-variant">sync_alt</span>
                  <span className="flex-1">Convertir en</span>
                  <span className="material-symbols-outlined text-[16px] text-on-surface-variant">chevron_right</span>
                </button>
              )}
              {COLORABLE.has(nodeName) && (
                <button type="button" onClick={() => setMenu({ ...m, panel: 'color' })} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
                  <span className="material-symbols-outlined text-[18px] text-on-surface-variant">palette</span>
                  <span className="flex-1">Color</span>
                  <span className="material-symbols-outlined text-[16px] text-on-surface-variant">chevron_right</span>
                </button>
              )}
              <button type="button" onClick={() => run(() => duplicateBlock(editor, m.target.pos))} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
                <span className="material-symbols-outlined text-[18px] text-on-surface-variant">content_copy</span>
                <span className="flex-1">Duplicar</span>
                <span className="text-xs text-on-surface-variant">{MOD}+D</span>
              </button>
              <button type="button" onClick={() => run(() => moveBlock(editor, -1, m.target.pos))} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
                <span className="material-symbols-outlined text-[18px] text-on-surface-variant">arrow_upward</span>
                <span className="flex-1">Mover arriba</span>
              </button>
              <button type="button" onClick={() => run(() => moveBlock(editor, 1, m.target.pos))} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
                <span className="material-symbols-outlined text-[18px] text-on-surface-variant">arrow_downward</span>
                <span className="flex-1">Mover abajo</span>
              </button>
              <div className="my-1 h-px bg-outline-variant/50" />
              <button type="button" onClick={() => run(() => deleteBlock(editor, m.target.pos))} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-error hover:bg-error-container/50">
                <span className="material-symbols-outlined text-[18px]">delete</span>
                <span className="flex-1">Eliminar</span>
              </button>
            </div>
          )}

          {m.panel === 'turn' && (
            <div className="w-52 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl">
              <button type="button" onClick={() => setMenu({ ...m, panel: 'main' })} className="mb-1 flex items-center gap-1 px-2 py-1 text-xs font-bold uppercase tracking-wide text-on-surface-variant/80 hover:text-on-surface">
                <span className="material-symbols-outlined text-[16px]">chevron_left</span>Convertir en
              </button>
              {TURN_INTO.map((o) => (
                <button
                  key={o.id}
                  type="button"
                  onClick={() => run(() => { selectInside(editor, m.target); o.apply(editor) })}
                  className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high"
                >
                  <span className="material-symbols-outlined text-[18px] text-on-surface-variant">{o.icon}</span>
                  <span className="flex-1">{o.label}</span>
                </button>
              ))}
            </div>
          )}

          {m.panel === 'color' && (
            <ColorPalette
              activeText={null}
              activeHighlight={null}
              onText={(v) => run(() => {
                selectWholeContent(editor, m.target)
                if (v) editor.chain().focus().setColor(v).run(); else editor.chain().focus().unsetColor().run()
              })}
              onHighlight={(v) => run(() => {
                selectWholeContent(editor, m.target)
                if (v) editor.chain().focus().setHighlight({ color: v }).run(); else editor.chain().focus().unsetHighlight().run()
              })}
            />
          )}
        </div>,
        document.body,
      )}
    </>
  )
}
