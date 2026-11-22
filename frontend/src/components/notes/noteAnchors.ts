import type { Node as PMNode } from '@tiptap/pm/model'
import type { NoteDoc, NoteLinkAttrs, NoteNode } from '../../types'

// Un enlace entre apuntes apunta a un fragmento de texto de otro documento. El fragmento no se marca en el
// destino (así no se toca ese documento): se guarda la cita con un poco de contexto y se vuelve a localizar
// cada vez, como hacen las anotaciones web. Si el texto cambia mucho, el enlace sigue llevando al documento.

const CONTEXT = 40
const MAX_QUOTE = 500

export interface FlatText {
  text: string
  // pos[i] = posición del documento justo antes del carácter i de `text`
  pos: number[]
}

// Texto plano del documento con su correspondencia con las posiciones de ProseMirror.
// Entre bloques de texto va un salto de línea y cada nodo en línea que no es texto (menciones, imágenes) cuenta como un espacio.
export function flatten(doc: PMNode): FlatText {
  let text = ''
  const pos: number[] = []

  doc.descendants((node, p) => {
    if (node.isText) {
      const t = (node.text ?? '').replace(/\u00a0/g, ' ')
      for (let i = 0; i < t.length; i++) pos.push(p + i)
      text += t
      return false
    }
    if (node.isTextblock) {
      if (text.length > 0) { text += '\n'; pos.push(p) }
      return true
    }
    if (node.isLeaf && node.isInline) {
      text += ' '
      pos.push(p)
    }
    return true
  })

  return { text, pos }
}

// Cita (con contexto) del texto que hay entre dos posiciones del documento; null si no hay texto
export function buildAnchor(doc: PMNode, from: number, to: number): Pick<NoteLinkAttrs, 'quote' | 'prefix' | 'suffix'> | null {
  const flat = flatten(doc)
  let start = flat.pos.findIndex((p) => p >= from)
  let end = -1
  for (let i = flat.pos.length - 1; i >= 0; i--) {
    if (flat.pos[i] < to) { end = i; break }
  }
  if (start === -1 || end < start) return null

  // Sin espacios ni saltos en los extremos
  while (start <= end && /\s/.test(flat.text[start])) start++
  while (end >= start && /\s/.test(flat.text[end])) end--
  if (end < start) return null

  const quote = flat.text.slice(start, end + 1).slice(0, MAX_QUOTE)
  return {
    quote,
    prefix: flat.text.slice(Math.max(0, start - CONTEXT), start).slice(-CONTEXT),
    suffix: flat.text.slice(end + 1, end + 1 + CONTEXT),
  }
}

function tailMatch(hay: string, needle: string): number {
  let n = 0
  while (n < needle.length && n < hay.length && hay[hay.length - 1 - n] === needle[needle.length - 1 - n]) n++
  return n
}

function headMatch(hay: string, needle: string): number {
  let n = 0
  while (n < needle.length && n < hay.length && hay[n] === needle[n]) n++
  return n
}

// Rango (posiciones del documento) donde está la cita; null si ya no aparece
export function findQuote(doc: PMNode, attrs: Pick<NoteLinkAttrs, 'quote' | 'prefix' | 'suffix'>): { from: number; to: number } | null {
  if (!attrs.quote.trim()) return null
  const flat = flatten(doc)
  const hay = flat.text.toLowerCase()
  const prefix = attrs.prefix.toLowerCase()
  const suffix = attrs.suffix.toLowerCase()

  const search = (needle: string, useContext: boolean) => {
    let from = 0
    let best = -1
    let bestScore = -1
    for (let i = hay.indexOf(needle, from); i !== -1; i = hay.indexOf(needle, from)) {
      const score = useContext ? tailMatch(hay.slice(0, i), prefix) + headMatch(hay.slice(i + needle.length), suffix) : 0
      if (score > bestScore) { best = i; bestScore = score }
      from = i + 1
    }
    return best === -1 ? null : { start: best, length: needle.length }
  }

  let hit = search(attrs.quote.toLowerCase(), true)
  // Una cita que cruzaba varios bloques: se busca su primera línea
  if (!hit) {
    const first = attrs.quote.split('\n')[0].trim().toLowerCase()
    if (first.length >= 4) hit = search(first, false)
  }
  if (!hit) return null

  return { from: flat.pos[hit.start], to: flat.pos[hit.start + hit.length - 1] + 1 }
}

export interface ContextSlice {
  doc: NoteDoc
  // Título bajo el que está el fragmento (el último título anterior)
  crumb: string | null
}

const MAX_CONTEXT_CHARS = 1800
const FALLBACK_BLOCKS = 4

// Bloques alrededor del fragmento (o el principio del documento) para la previsualización
export function sliceContext(doc: PMNode, range: { from: number; to: number } | null): ContextSlice {
  const json = doc.toJSON() as { content?: NoteNode[] }
  const blocks = json.content ?? []

  if (blocks.length === 0) return { doc: { type: 'doc', content: [{ type: 'paragraph' }] }, crumb: null }

  let start = 0
  let end = Math.min(blocks.length - 1, FALLBACK_BLOCKS - 1)

  if (range) {
    const idx = doc.resolve(Math.min(range.from, doc.content.size)).index(0)
    start = Math.max(0, idx - 1)
    end = Math.min(blocks.length - 1, idx + 1)
    const size = (i: number) => doc.child(i).textContent.length
    // Si los vecinos son enormes se muestra solo el bloque del fragmento
    if ([...Array(end - start + 1).keys()].reduce((sum, k) => sum + size(start + k), 0) > MAX_CONTEXT_CHARS) {
      start = idx
      end = idx
    }
  }

  let crumb: string | null = null
  for (let i = start - 1; i >= 0; i--) {
    if (doc.child(i).type.name === 'heading') { crumb = doc.child(i).textContent.trim() || null; break }
  }

  return { doc: { type: 'doc', content: blocks.slice(start, end + 1) }, crumb }
}
