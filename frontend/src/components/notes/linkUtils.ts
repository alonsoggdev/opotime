import type { Editor } from '@tiptap/core'
import { TextSelection } from '@tiptap/pm/state'

export interface LinkTarget {
  from: number
  to: number
  href: string
}

// Convierte lo escrito en una URL válida (añade https:// o mailto:) o devuelve null
export function normalizeUrl(input: string): string | null {
  const value = input.trim()
  if (!value) return null
  let candidate = value
  if (!/^(https?:|mailto:|tel:)/i.test(value) && !value.startsWith('/') && !value.startsWith('#')) {
    candidate = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? `mailto:${value}` : `https://${value}`
  }
  if (/^(\/|#)/.test(candidate)) return candidate
  try {
    const url = new URL(candidate)
    if (!['http:', 'https:', 'mailto:', 'tel:'].includes(url.protocol)) return null
    if (url.protocol.startsWith('http') && !url.hostname.includes('.')) return null
    return candidate
  } catch {
    return null
  }
}

// Texto que hay que enlazar al pulsar Ctrl/⌘+K o el botón de enlace: la selección o el enlace bajo el cursor
export function currentLinkTarget(editor: Editor): LinkTarget | null {
  const { selection } = editor.state
  // Solo texto: con una imagen o un bloque seleccionado no hay nada que enlazar
  if (!(selection instanceof TextSelection)) return null
  if (editor.isActive('link')) {
    editor.chain().extendMarkRange('link').run()
    const { from, to } = editor.state.selection
    return { from, to, href: (editor.getAttributes('link').href as string | undefined) ?? '' }
  }
  if (selection.empty) return null
  return { from: selection.from, to: selection.to, href: '' }
}

// Solo se enlazan esquemas seguros (nunca javascript: ni data:)
export function safeHref(href: string): string {
  return /^(https?:|mailto:|tel:|\/|#)/i.test(href) ? href : '#'
}
