/* eslint-disable react-refresh/only-export-components -- una extensión de TipTap y su vista de React van juntas */
import { useState } from 'react'
import { Node, mergeAttributes } from '@tiptap/core'
import { NodeViewContent, NodeViewWrapper, ReactNodeViewRenderer } from '@tiptap/react'
import type { NodeViewProps } from '@tiptap/react'
import { FailureBadge } from '../FailureBadge'

export interface FailureOption {
  text: string
  correct: boolean
  selected: boolean
}

const LETTERS = 'abcdefghij'

function formatDate(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(`${iso}T12:00:00`)
  return Number.isNaN(d.getTime()) ? '' : new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' }).format(d)
}

function FailureCardView({ node }: NodeViewProps) {
  const [collapsed, setCollapsed] = useState(false)
  const options = (node.attrs.options ?? []) as FailureOption[]
  const result = node.attrs.result as 'wrong' | 'blank' | 'correct' | null
  const blank = result === 'blank'
  const date = formatDate(node.attrs.date)

  return (
    <NodeViewWrapper className="note-failure" data-result={result ?? 'wrong'} data-question-id={node.attrs.questionId}>
      <div contentEditable={false}>
        <div className="note-failure-head">
          <span className="material-symbols-outlined" style={{ fontSize: 16, fontVariationSettings: "'FILL' 1" }}>
            {blank ? 'radio_button_unchecked' : 'cancel'}
          </span>
          <span>{blank ? 'Pregunta en blanco' : 'Pregunta fallada'}{date ? ` · ${date}` : ''}</span>
          <FailureBadge questionIds={node.attrs.questionId ? [node.attrs.questionId] : []} />
          <button
            type="button"
            onClick={() => setCollapsed((v) => !v)}
            title={collapsed ? 'Mostrar respuestas' : 'Ocultar respuestas'}
            className="ml-auto flex items-center rounded p-0.5 text-current opacity-70 hover:bg-on-surface/10 hover:opacity-100"
          >
            <span className="material-symbols-outlined" style={{ fontSize: 18 }}>
              {collapsed ? 'expand_more' : 'expand_less'}
            </span>
          </button>
        </div>
        <p className="note-failure-statement">{node.attrs.statement}</p>
        {!collapsed && (
          <>
            <ul className="note-failure-options">
              {options.map((o, i) => {
                const cls = o.correct ? 'is-correct' : o.selected ? 'is-wrong' : ''
                return (
                  <li key={i} className={cls}>
                    <strong>{LETTERS[i]})</strong>
                    <span style={{ flex: 1 }}>{o.text}</span>
                    {o.selected && (
                      <span className="material-symbols-outlined" style={{ fontSize: 18, color: o.correct ? 'var(--note-success)' : 'var(--note-danger)' }}>
                        {o.correct ? 'check' : 'close'}
                      </span>
                    )}
                    {!o.selected && o.correct && <span style={{ fontSize: 12, fontWeight: 700, color: 'var(--note-success)' }}>correcta</span>}
                  </li>
                )
              })}
            </ul>
            {node.attrs.explanation && (
              <p className="note-failure-explanation">
                <strong>Explicación:</strong> {node.attrs.explanation}
              </p>
            )}
          </>
        )}
      </div>
      <div className="note-failure-why">
        <p className="note-failure-why-label" contentEditable={false}>Por qué fallé / cómo recordarlo</p>
        <NodeViewContent />
      </div>
    </NodeViewWrapper>
  )
}

// Tarjeta con una pregunta fallada enviada desde un test. Guarda una copia de la pregunta (no un enlace)
// para que los apuntes no cambien si luego se edita el banco; el cuerpo es editable ("por qué fallé").
export const FailureCard = Node.create({
  name: 'failureCard',
  group: 'block',
  content: 'block+',
  defining: true,
  isolating: true,
  draggable: true,

  addAttributes() {
    return {
      questionId: { default: null },
      testId: { default: null },
      date: { default: null },
      statement: { default: '' },
      options: {
        default: [] as FailureOption[],
        parseHTML: (el) => {
          try { return JSON.parse(el.getAttribute('data-options') ?? '[]') } catch { return [] }
        },
        renderHTML: (attrs) => ({ 'data-options': JSON.stringify(attrs.options ?? []) }),
      },
      result: { default: 'wrong' },
      explanation: { default: null },
    }
  },

  parseHTML() {
    return [{ tag: 'div[data-type="failure-card"]' }]
  },

  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'failure-card' }), 0]
  },

  addNodeView() {
    return ReactNodeViewRenderer(FailureCardView)
  },

  renderMarkdown(node, helpers) {
    const attrs = node.attrs ?? {}
    const options = (attrs.options ?? []) as FailureOption[]
    const lines = [`> **Pregunta fallada:** ${attrs.statement ?? ''}`, '>']
    options.forEach((o, i) => {
      const mark = o.correct ? ' ✅' : o.selected ? ' ❌' : ''
      lines.push(`> - ${LETTERS[i]}) ${o.text}${mark}`)
    })
    // Con varios párrafos, cada línea lleva su «>» para no salirse de la cita
    if (attrs.explanation) lines.push('>', ...`*Explicación:* ${attrs.explanation}`.split(/\r?\n/).map((l) => (l.trim() === '' ? '>' : `> ${l}`)))
    const why = helpers.renderChildren(node.content ?? [], '\n\n').trim()
    if (why) lines.push('>', ...why.split('\n').map((l) => (l.trim() === '' ? '>' : `> ${l}`)))
    return lines.join('\n')
  },
})
