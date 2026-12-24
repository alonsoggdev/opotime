/* eslint-disable react-refresh/only-export-components -- una extensión de TipTap y su vista de React van juntas */
import { useEffect, useRef, useState } from 'react'
import { Node, mergeAttributes } from '@tiptap/core'
import { NodeViewContent, NodeViewWrapper, ReactNodeViewRenderer } from '@tiptap/react'
import type { NodeViewProps } from '@tiptap/react'
import { CALLOUT_EMOJIS, CALLOUT_TONES } from '../noteConstants'
import type { CalloutTone } from '../noteConstants'
import { FailureBadge } from '../FailureBadge'

declare module '@tiptap/core' {
  interface Commands<ReturnType> {
    callout: {
      // Envuelve el bloque actual en un callout
      setCallout: (attrs?: { icon?: string; tone?: CalloutTone }) => ReturnType
    }
  }
}

function CalloutView({ node, updateAttributes, editor }: NodeViewProps) {
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!open) return
    function onDown(e: MouseEvent) {
      if (!ref.current?.contains(e.target as Element)) setOpen(false)
    }
    document.addEventListener('mousedown', onDown)
    return () => document.removeEventListener('mousedown', onDown)
  }, [open])

  return (
    <NodeViewWrapper className="note-callout" data-tone={node.attrs.tone}>
      <div ref={ref} className="note-callout-icon" contentEditable={false}>
        <button
          type="button"
          title="Cambiar icono y color"
          disabled={!editor.isEditable}
          onClick={() => setOpen((v) => !v)}
        >
          {node.attrs.icon}
        </button>
        {open && (
          <div className="absolute left-0 top-full z-30 mt-1 w-64 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-3 shadow-xl">
            <p className="mb-1.5 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant">Color</p>
            <div className="mb-3 flex gap-1.5">
              {CALLOUT_TONES.map((t) => (
                <button
                  key={t.value}
                  type="button"
                  title={t.label}
                  onClick={() => updateAttributes({ tone: t.value })}
                  className={`h-6 w-6 rounded-full border-2 transition-transform hover:scale-110 ${node.attrs.tone === t.value ? 'border-on-surface' : 'border-transparent'}`}
                  style={{ background: t.dot }}
                />
              ))}
            </div>
            <p className="mb-1.5 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant">Icono</p>
            <div className="grid grid-cols-10 gap-0.5">
              {CALLOUT_EMOJIS.map((emoji) => (
                <button
                  key={emoji}
                  type="button"
                  onClick={() => { updateAttributes({ icon: emoji }); setOpen(false) }}
                  className="flex h-6 w-6 items-center justify-center rounded text-base hover:bg-surface-container-high"
                >
                  {emoji}
                </button>
              ))}
            </div>
          </div>
        )}
      </div>
      <NodeViewContent className="note-callout-body" />
      <div className="note-callout-badge" contentEditable={false}><FailureBadge questionIds={node.attrs.questionIds ?? []} /></div>
    </NodeViewWrapper>
  )
}

export const Callout = Node.create({
  name: 'callout',
  group: 'block',
  content: 'block+',
  defining: true,

  addAttributes() {
    return {
      icon: { default: '💡' },
      tone: { default: 'info' },
      // Preguntas falladas que explica: cuando estén todas aprendidas, el recuadro se puede quitar
      questionIds: {
        default: [] as number[],
        parseHTML: (el) => (el.getAttribute('data-question-ids') ?? '').split(',').map(Number).filter((id) => id > 0),
        renderHTML: (attrs) => (attrs.questionIds?.length ? { 'data-question-ids': attrs.questionIds.join(',') } : {}),
      },
    }
  },

  parseHTML() {
    return [{ tag: 'div[data-type="callout"]' }]
  },

  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'callout' }), 0]
  },

  addNodeView() {
    return ReactNodeViewRenderer(CalloutView)
  },

  addCommands() {
    return {
      setCallout: (attrs) => ({ commands }) => commands.wrapIn(this.name, attrs),
    }
  },

  // Al exportar a Markdown: una cita con el icono delante
  renderMarkdown(node, helpers) {
    const body = helpers.renderChildren(node.content ?? [], '\n\n')
    const lines = `${node.attrs?.icon ?? '💡'} ${body}`.split('\n')
    return lines.map((line) => (line.trim() === '' ? '>' : `> ${line}`)).join('\n')
  },
})
