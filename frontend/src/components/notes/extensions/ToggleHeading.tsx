/* eslint-disable react-refresh/only-export-components -- una extensión de TipTap y su vista de React van juntas */
import { InputRule, Node, mergeAttributes } from '@tiptap/core'
import type { Editor } from '@tiptap/core'
import { NodeViewContent, NodeViewWrapper, ReactNodeViewRenderer } from '@tiptap/react'
import type { NodeViewProps } from '@tiptap/react'
import { Fragment } from '@tiptap/pm/model'
import type { Node as PMNode, ResolvedPos } from '@tiptap/pm/model'
import { TextSelection } from '@tiptap/pm/state'
import type { Transaction } from '@tiptap/pm/state'

type Level = 1 | 2 | 3

declare module '@tiptap/core' {
  interface Commands<ReturnType> {
    toggleHeading: {
      // Convierte el bloque actual (texto o título) en un título desplegable; si ya lo es, cambia su nivel
      setToggleHeading: (level: Level) => ReturnType
      // Deshace el desplegable: el título pasa a ser un título normal (o texto) y sus hijos quedan debajo
      unsetToggleHeading: (to: Level | 'paragraph') => ReturnType
    }
  }
}

const NAME = 'toggleHeading'
const SUMMARY = 'toggleHeadingSummary'
const CONTENT = 'toggleHeadingContent'

// ── Vista ────────────────────────────────────────────────────────────────────

function ToggleHeadingView({ node, editor, getPos }: NodeViewProps) {
  const open = node.attrs.open !== false

  function toggle() {
    const pos = getPos()
    if (typeof pos !== 'number') return
    // Abrir o cerrar no entra en el historial: deshacer no debe "cerrar" lo que se acaba de abrir
    editor.view.dispatch(editor.state.tr.setNodeMarkup(pos, undefined, { ...node.attrs, open: !open }).setMeta('addToHistory', false))
  }

  return (
    <NodeViewWrapper className="note-toggle-heading" data-level={node.attrs.level} data-open={open ? 'true' : 'false'}>
      <button
        type="button"
        contentEditable={false}
        onMouseDown={(e) => e.preventDefault()}
        onClick={toggle}
        aria-label={open ? 'Cerrar el desplegable' : 'Abrir el desplegable'}
        aria-expanded={open}
        title={open ? 'Cerrar' : 'Abrir'}
        className="note-toggle-heading-arrow"
      />
      <NodeViewContent className="note-toggle-heading-body" />
    </NodeViewWrapper>
  )
}

// ── Utilidades de ProseMirror ────────────────────────────────────────────────

// Profundidad del título desplegable que contiene la posición (con el cursor en su título o en un hijo); -1 si no hay
function toggleDepth($pos: ResolvedPos): number {
  for (let d = $pos.depth; d > 0; d--) {
    if ($pos.node(d).type.name === NAME) return d
  }
  return -1
}

// ¿El cursor está en el título (no en los hijos) de un título desplegable?
export function inToggleSummary(editor: Editor): boolean {
  return editor.state.selection.$from.parent.type.name === SUMMARY
}

// Nivel del título desplegable en el que está el cursor (solo si está en su título)
export function activeToggleLevel(editor: Editor): number | null {
  const { $from } = editor.state.selection
  if ($from.parent.type.name !== SUMMARY) return null
  return $from.node($from.depth - 1).attrs.level as number
}

const isEmptyParagraph = (n: PMNode) => n.type.name === 'paragraph' && n.content.size === 0

// Hijos reales de un desplegable (sin el párrafo vacío que se crea por defecto)
function realChildren(content: PMNode): PMNode[] {
  const kids: PMNode[] = []
  content.forEach((c) => kids.push(c))
  return kids.length === 1 && isEmptyParagraph(kids[0]) ? [] : kids
}

function buildToggle(tr: Transaction, level: Level, title: Fragment, children: PMNode[], open = true): PMNode {
  const { schema } = tr.doc.type
  const kids = children.length > 0 ? children : [schema.nodes.paragraph.create()]
  return schema.nodes[NAME].create({ level, open }, [
    schema.nodes[SUMMARY].create(null, title),
    schema.nodes[CONTENT].create(null, kids),
  ])
}

// Sustituye el bloque desde `from` y deja el cursor al final del título
function caretAt(tr: Transaction, pos: number) {
  tr.setSelection(TextSelection.near(tr.doc.resolve(Math.min(pos, tr.doc.content.size)), -1))
}

// ── Extensión ────────────────────────────────────────────────────────────────

// Título desplegable (toggle heading) como en Notion: un título de nivel 1-3 con una flecha que
// oculta o muestra los bloques que cuelgan de él. Se crea con «/», con «>#» + espacio (o «>##»,
// «>###») o convirtiendo un título o un texto; al convertirlo de nuevo en título, sus hijos se
// quedan debajo del título.
export const ToggleHeadingSummary = Node.create({
  name: SUMMARY,
  content: 'inline*',
  defining: true,
  selectable: false,

  parseHTML() {
    return [{ tag: 'div[data-type="toggleHeadingSummary"]' }]
  },
  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'toggleHeadingSummary' }), 0]
  },
})

export const ToggleHeadingContent = Node.create({
  name: CONTENT,
  content: 'block*',
  defining: true,
  selectable: false,

  parseHTML() {
    return [{ tag: 'div[data-type="toggleHeadingContent"]' }]
  },
  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'toggleHeadingContent' }), 0]
  },
})

export const ToggleHeading = Node.create({
  name: NAME,
  group: 'block',
  content: `${SUMMARY} ${CONTENT}`,
  defining: true,
  draggable: true,

  addAttributes() {
    return {
      level: {
        default: 1,
        parseHTML: (el) => Math.min(3, Math.max(1, Number(el.getAttribute('data-level')) || 1)),
        renderHTML: (attrs) => ({ 'data-level': String(attrs.level) }),
      },
      open: {
        default: true,
        parseHTML: (el) => el.getAttribute('data-open') !== 'false',
        renderHTML: (attrs) => ({ 'data-open': attrs.open === false ? 'false' : 'true' }),
      },
    }
  },

  parseHTML() {
    return [{ tag: 'div[data-type="toggleHeading"]' }]
  },

  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'toggleHeading' }), 0]
  },

  addNodeView() {
    return ReactNodeViewRenderer(ToggleHeadingView)
  },

  addCommands() {
    return {
      setToggleHeading: (level) => ({ tr, dispatch }) => {
        const { $from } = tr.selection
        const parent = $from.parent

        // Ya es un título desplegable: solo cambia de nivel
        if (parent.type.name === SUMMARY) {
          const th = $from.depth - 1
          if (dispatch) tr.setNodeMarkup($from.before(th), undefined, { ...$from.node(th).attrs, level })
          return true
        }

        if (parent.type.name !== 'paragraph' && parent.type.name !== 'heading') return false

        const depth = $from.depth
        const from = $from.before(depth)
        const container = $from.node(depth - 1)
        const toggle = buildToggle(tr, level, parent.content, [])
        if (!container.canReplaceWith($from.index(depth - 1), $from.indexAfter(depth - 1), toggle.type)) return false

        if (dispatch) {
          tr.replaceWith(from, from + parent.nodeSize, toggle)
          // Cursor al final del título (de la flecha cuenta 1, del título otro más)
          caretAt(tr, from + 2 + parent.content.size)
        }
        return true
      },

      unsetToggleHeading: (to) => ({ tr, dispatch }) => {
        const { $from } = tr.selection
        const d = toggleDepth($from)
        if (d < 0) return false

        const th = $from.node(d)
        const from = $from.before(d)
        const { schema } = tr.doc.type
        const title = th.child(0)
        const heading = to === 'paragraph'
          ? schema.nodes.paragraph.create(null, title.content)
          : schema.nodes.heading.create({ level: to }, title.content)

        if (dispatch) {
          tr.replaceWith(from, from + th.nodeSize, [heading, ...realChildren(th.child(1))])
          caretAt(tr, from + 1 + title.content.size)
        }
        return true
      },
    }
  },

  addInputRules() {
    return [
      // «>#» + espacio crea un título 1 desplegable; «>##», «>###» los de nivel 2 y 3 (como en Notion)
      new InputRule({
        find: /^>(#{1,3})\s$/,
        handler: ({ range, match, chain }) => {
          chain().deleteRange(range).setToggleHeading(match[1].length as Level).run()
        },
      }),
    ]
  },

  addKeyboardShortcuts() {
    return {
      // Intro en el título: lo que sigue al cursor baja a un bloque nuevo (dentro si está abierto, debajo si no)
      Enter: ({ editor }) => {
        // Con texto seleccionado en el título, primero se borra la selección
        if (!editor.state.selection.empty && editor.state.selection.$from.parent.type.name === SUMMARY) editor.commands.deleteSelection()
        const { state, view } = editor
        const { $from } = state.selection

        if ($from.parent.type.name === SUMMARY) {
          const d = $from.depth - 1
          const th = $from.node(d)
          const thPos = $from.before(d)
          const summary = th.child(0)
          const content = th.child(1)
          const contentStart = thPos + 1 + summary.nodeSize + 1
          const rest = $from.parent.content.cut($from.parentOffset)
          const para = state.schema.nodes.paragraph.create(null, rest)
          const tr = state.tr
          const open = th.attrs.open !== false
          // Dónde empieza el bloque nuevo (en el documento antes de los cambios)
          const anchor = open ? contentStart : thPos + th.nodeSize

          if (open) {
            const empty = realChildren(content).length === 0
            if (empty) {
              // El párrafo vacío que trae un desplegable nuevo se aprovecha (con lo que baje del título)
              tr.replaceWith(contentStart, contentStart + content.content.size, para)
            } else {
              tr.insert(contentStart, para)
            }
          } else {
            // Cerrado: el bloque nuevo va debajo del desplegable
            tr.insert(thPos + th.nodeSize, para)
          }

          // Lo que seguía al cursor se quita del título (está antes: desplaza la posición del nuevo bloque)
          if (rest.size > 0) tr.delete($from.pos, $from.end())
          tr.setSelection(TextSelection.near(tr.doc.resolve(tr.mapping.map(anchor, -1) + 1)))
          view.dispatch(tr.scrollIntoView())
          return true
        }

        // Intro en un párrafo vacío al final de los hijos: el bloque sale del desplegable (como "quitar sangría")
        if (state.selection.empty && $from.parent.type.name === 'paragraph' && isEmptyParagraph($from.parent) && $from.depth >= 2) {
          const content = $from.node($from.depth - 1)
          if (content.type.name === CONTENT && $from.index($from.depth - 1) === content.childCount - 1) {
            return outdent(editor)
          }
        }
        return false
      },

      // Retroceso al principio del título: deja de ser desplegable (texto si está vacío, título normal si no)
      Backspace: ({ editor }) => {
        const { state } = editor
        const { $from, empty } = state.selection
        if (!empty || $from.parent.type.name !== SUMMARY || $from.parentOffset !== 0) return false
        const level = $from.node($from.depth - 1).attrs.level as Level
        return editor.commands.unsetToggleHeading($from.parent.content.size === 0 ? 'paragraph' : level)
      },

      // Ctrl/⌘ + Intro abre o cierra el desplegable en el que está el cursor
      'Mod-Enter': ({ editor }) => {
        const { state, view } = editor
        const d = toggleDepth(state.selection.$from)
        if (d < 0) return false
        const th = state.selection.$from.node(d)
        view.dispatch(state.tr.setNodeMarkup(state.selection.$from.before(d), undefined, { ...th.attrs, open: th.attrs.open === false }).setMeta('addToHistory', false))
        return true
      },

      // Tab mete el bloque en el desplegable que tiene justo encima; Mayús + Tab lo saca
      Tab: ({ editor }) => (usesTabElsewhere(editor) ? false : indentIntoToggle(editor)),
      'Shift-Tab': ({ editor }) => (usesTabElsewhere(editor) ? false : outdent(editor)),
    }
  },

  // Markdown: el título como encabezado y sus hijos debajo
  renderMarkdown(node, helpers) {
    const kids = node.content ?? []
    const title = helpers.renderChildren(kids.find((c) => c.type === SUMMARY)?.content ?? [], '')
    const body = helpers.renderChildren(kids.find((c) => c.type === CONTENT)?.content ?? [], '\n\n').trim()
    const level = Math.min(3, Math.max(1, Number(node.attrs?.level) || 1))
    return `${'#'.repeat(level)} ${title}${body ? `\n\n${body}` : ''}`
  },
})

// Tab ya tiene otro uso en listas y tablas
const usesTabElsewhere = (editor: Editor) => editor.isActive('listItem') || editor.isActive('taskItem') || editor.isActive('table')

// Bloque (hijo directo del documento o de un desplegable) que contiene el cursor
function blockAtCursor($from: ResolvedPos): { depth: number; pos: number; node: PMNode; index: number; parent: PMNode } | null {
  for (let d = $from.depth; d > 0; d--) {
    const parent = $from.node(d - 1)
    if (parent.type.name === 'doc' || parent.type.name === CONTENT) {
      return { depth: d, pos: $from.before(d), node: $from.node(d), index: $from.index(d - 1), parent }
    }
  }
  return null
}

function indentIntoToggle(editor: Editor): boolean {
  const { state, view } = editor
  const block = blockAtCursor(state.selection.$from)
  if (!block || block.index === 0) return false
  const prev = block.parent.child(block.index - 1)
  if (prev.type.name !== NAME) return false

  const prevPos = block.pos - prev.nodeSize
  const tr = state.tr
  tr.delete(block.pos, block.pos + block.node.nodeSize)
  // Al final de los hijos: justo antes del cierre del contenido y del propio desplegable
  const end = prevPos + prev.nodeSize - 2
  const hasOnlyEmpty = realChildren(prev.child(1)).length === 0
  if (hasOnlyEmpty) {
    // El párrafo vacío por defecto se sustituye por el bloque
    const emptyStart = prevPos + 1 + prev.child(0).nodeSize + 1
    tr.replaceWith(emptyStart, end, block.node)
  } else {
    tr.insert(end, block.node)
  }
  tr.setNodeMarkup(prevPos, undefined, { ...prev.attrs, open: true })
  caretAt(tr, tr.mapping.map(end))
  view.dispatch(tr.scrollIntoView())
  return true
}

function outdent(editor: Editor): boolean {
  const { state, view } = editor
  const { $from } = state.selection
  const block = blockAtCursor($from)
  if (!block || block.parent.type.name !== CONTENT) return false

  // block.parent es el contenido del desplegable: su padre es el desplegable
  const thDepth = block.depth - 2
  const th = $from.node(thDepth)
  const thPos = $from.before(thDepth)
  const tr = state.tr
  const afterToggle = thPos + th.nodeSize
  tr.insert(afterToggle, block.node)
  tr.delete(block.pos, block.pos + block.node.nodeSize)
  caretAt(tr, tr.mapping.map(afterToggle) + 1)
  view.dispatch(tr.scrollIntoView())
  return true
}
