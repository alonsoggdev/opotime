import { createContext } from 'react'
import type { Node as PMNode } from '@tiptap/pm/model'
import type { Editor } from '@tiptap/core'
import type { FailureProgress } from '../../types'

export type ProgressMap = Record<string, FailureProgress>

// Cómo va cada pregunta fallada que hay en los apuntes abiertos (por question_id)
export const FailureProgressContext = createContext<ProgressMap>({})

const FAILURES_HEADING = 'Mis fallos'

// Preguntas a las que está enlazado un bloque: la de su tarjeta o las que explica un recuadro
function linkedQuestions(node: PMNode): number[] {
  if (node.type.name === 'failureCard') return node.attrs.questionId ? [Number(node.attrs.questionId)] : []
  if (node.type.name === 'callout') return (node.attrs.questionIds ?? []) as number[]
  return []
}

// Resumen de varias preguntas: manda la que peor va. null si no se sabe nada de ellas.
export function summarize(ids: number[], progress: ProgressMap): FailureProgress | null {
  const known = ids.map((id) => progress[id]).filter((p): p is FailureProgress => p !== undefined)
  if (known.length === 0 || known.length < ids.length) return null
  return known.reduce((worst, p) => (Number(p.learned) - Number(worst.learned) || p.step - worst.step) < 0 ? p : worst)
}

// Tarjetas y recuadros con todas sus preguntas aprendidas
export function learnedBlocks(doc: PMNode, progress: ProgressMap): { from: number; to: number }[] {
  const blocks: { from: number; to: number }[] = []
  doc.descendants((node, pos) => {
    if (!summarize(linkedQuestions(node), progress)?.learned) return true
    blocks.push({ from: pos, to: pos + node.nodeSize })
    return false
  })
  return blocks
}

// Los quita en un solo paso (Ctrl+Z los recupera) y, si se queda vacía, también la sección «Mis fallos»
export function removeLearnedBlocks(editor: Editor, progress: ProgressMap): number {
  const { tr } = editor.state
  const blocks = learnedBlocks(tr.doc, progress)
  if (blocks.length === 0) return 0
  for (const { from, to } of [...blocks].reverse()) {
    // Un desplegable o un recuadro no puede quedarse sin contenido: delete() deja un párrafo vacío
    const $from = tr.doc.resolve(from)
    if ($from.parent.childCount === 1) tr.replaceWith(from, to, editor.schema.nodes.paragraph.create())
    else tr.delete(from, to)
  }

  const nodes: { node: PMNode; pos: number }[] = []
  tr.doc.forEach((node, pos) => { nodes.push({ node, pos }) })
  const at = nodes.findIndex(({ node }) => node.type.name === 'heading' && node.textContent.trim() === FAILURES_HEADING)
  if (at >= 0) {
    let next = at + 1
    while (nodes[next]?.node.type.name === 'paragraph' && nodes[next].node.content.size === 0) next++
    const after = nodes[next]
    if (!after) tr.replaceWith(nodes[at].pos, tr.doc.content.size, editor.schema.nodes.paragraph.create())
    else if (after.node.type.name === 'heading' && after.node.attrs.level <= nodes[at].node.attrs.level) tr.delete(nodes[at].pos, after.pos)
  }

  editor.view.dispatch(tr)
  return blocks.length
}
