import { Mark, mergeAttributes } from '@tiptap/core'
import type { NoteKind } from '../../../types'

declare module '@tiptap/core' {
  interface Commands<ReturnType> {
    noteLink: {
      setNoteLink: (attrs: { kind: NoteKind; id: number; quote: string; prefix: string; suffix: string }) => ReturnType
      unsetNoteLink: () => ReturnType
    }
  }
}

// Enlace a un fragmento de otro apunte (de un tema o de un anexo). Al pasar el ratón o pulsar se abre una
// previsualización flotante del texto enlazado, sin salir del apunte; ver NoteLinkPreview.
export const NoteLink = Mark.create({
  name: 'noteLink',
  // Escribir justo después del enlace no lo alarga
  inclusive: false,

  addAttributes() {
    const attr = (name: string, fallback: unknown) => ({
      default: fallback,
      parseHTML: (el: HTMLElement) => el.getAttribute(`data-${name}`) ?? fallback,
      renderHTML: (attrs: Record<string, unknown>) => ({ [`data-${name}`]: String(attrs[name] ?? '') }),
    })
    return {
      kind: attr('kind', 'topic'),
      id: {
        default: 0,
        parseHTML: (el: HTMLElement) => Number(el.getAttribute('data-id')) || 0,
        renderHTML: (attrs: Record<string, unknown>) => ({ 'data-id': String(attrs.id ?? 0) }),
      },
      quote: attr('quote', ''),
      prefix: attr('prefix', ''),
      suffix: attr('suffix', ''),
    }
  },

  parseHTML() {
    return [{ tag: 'span[data-note-link]' }]
  },

  renderHTML({ HTMLAttributes }) {
    return ['span', mergeAttributes(HTMLAttributes, { 'data-note-link': '', class: 'note-ref' }), 0]
  },

  addCommands() {
    return {
      setNoteLink: (attrs) => ({ commands }) => commands.setMark(this.name, attrs),
      unsetNoteLink: () => ({ commands }) => commands.unsetMark(this.name),
    }
  },
})
