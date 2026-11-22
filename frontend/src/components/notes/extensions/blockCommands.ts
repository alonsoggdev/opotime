import { Extension } from '@tiptap/core'
import type { Editor } from '@tiptap/core'
import type { Node as PMNode } from '@tiptap/pm/model'
import { NodeSelection, TextSelection } from '@tiptap/pm/state'

// Bloque de primer nivel (hijo directo del documento) que contiene la selección
export function topBlockAt(editor: Editor, from?: number): { node: PMNode; pos: number; index: number } | null {
  const { state } = editor
  const { doc, selection } = state

  if (from === undefined && selection instanceof NodeSelection && selection.$from.depth === 0) {
    return { node: selection.node, pos: selection.from, index: selection.$from.index(0) }
  }

  const $pos = doc.resolve(from ?? selection.from)
  if ($pos.depth === 0) {
    const node = $pos.nodeAfter
    return node ? { node, pos: $pos.pos, index: $pos.index(0) } : null
  }

  return { node: $pos.node(1), pos: $pos.before(1), index: $pos.index(0) }
}

export function moveBlock(editor: Editor, direction: -1 | 1, from?: number): boolean {
  const block = topBlockAt(editor, from)
  if (!block) return false

  const { state, view } = editor
  const { doc, selection } = state
  const sibling = direction === -1 ? (block.index > 0 ? doc.child(block.index - 1) : null) : (block.index < doc.childCount - 1 ? doc.child(block.index + 1) : null)
  if (!sibling) return true // ya está en el borde: se consume la tecla igualmente

  const offset = selection.from - block.pos
  const tr = state.tr
  const end = block.pos + block.node.nodeSize
  const target = direction === -1 ? block.pos - sibling.nodeSize : block.pos + sibling.nodeSize

  tr.delete(block.pos, end)
  tr.insert(target, block.node)

  if (selection instanceof NodeSelection) {
    tr.setSelection(NodeSelection.create(tr.doc, target))
  } else {
    const inside = Math.min(target + Math.max(offset, 1), target + block.node.nodeSize - 1)
    tr.setSelection(TextSelection.near(tr.doc.resolve(inside)))
  }

  view.dispatch(tr.scrollIntoView())
  return true
}

export function duplicateBlock(editor: Editor, from?: number): boolean {
  const block = topBlockAt(editor, from)
  if (!block) return false

  const { state, view } = editor
  const insertAt = block.pos + block.node.nodeSize
  const tr = state.tr.insert(insertAt, block.node.type.create(block.node.attrs, block.node.content, block.node.marks))
  tr.setSelection(TextSelection.near(tr.doc.resolve(insertAt + 1)))
  view.dispatch(tr.scrollIntoView())
  return true
}

export function deleteBlock(editor: Editor, from?: number): boolean {
  const block = topBlockAt(editor, from)
  if (!block) return false

  const { state, view } = editor
  const tr = state.tr.delete(block.pos, block.pos + block.node.nodeSize)
  // Nunca se deja el documento sin bloques
  if (tr.doc.childCount === 0) tr.insert(0, state.schema.nodes.paragraph.create())
  const near = Math.min(block.pos, tr.doc.content.size)
  tr.setSelection(TextSelection.near(tr.doc.resolve(near), -1))
  view.dispatch(tr.scrollIntoView())
  return true
}

// Atajos de bloque como en Notion
export const BlockShortcuts = Extension.create({
  name: 'blockShortcuts',
  // Por debajo de los menús "/" y "@": con uno abierto, Esc lo cierra en vez de seleccionar el bloque
  priority: 50,

  addKeyboardShortcuts() {
    return {
      'Mod-Shift-ArrowUp': () => moveBlock(this.editor, -1),
      'Mod-Shift-ArrowDown': () => moveBlock(this.editor, 1),
      'Mod-d': () => duplicateBlock(this.editor),
      // Esc selecciona el bloque entero (para moverlo, duplicarlo o borrarlo)
      Escape: () => {
        const { selection } = this.editor.state
        if (selection instanceof NodeSelection) return false
        const block = topBlockAt(this.editor)
        if (!block) return false
        const view = this.editor.view
        view.dispatch(this.editor.state.tr.setSelection(NodeSelection.create(this.editor.state.doc, block.pos)))
        return true
      },
    }
  },
})
