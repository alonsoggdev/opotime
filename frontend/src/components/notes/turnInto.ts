import type { Editor } from '@tiptap/core'
import { activeToggleLevel, inToggleSummary } from './extensions/ToggleHeading'

// Opciones de «Convertir en» (también las usa el menú del bloque)
export interface TurnIntoOption {
  id: string
  label: string
  icon: string
  isActive: (editor: Editor) => boolean
  apply: (editor: Editor) => void
}

// Si el cursor está en el título de un desplegable, lo deshace antes de aplicar otra conversión
// (sus hijos pasan a quedar debajo, como en Notion)
function flatten(e: Editor) {
  if (inToggleSummary(e)) e.commands.unsetToggleHeading('paragraph')
}

const heading = (level: 1 | 2 | 3) => (e: Editor) => {
  if (inToggleSummary(e)) e.chain().focus().unsetToggleHeading(level).run()
  else e.chain().focus().clearNodes().setNode('heading', { level }).run()
}

const toggleHeading = (level: 1 | 2 | 3) => (e: Editor) => { e.chain().focus().setToggleHeading(level).run() }

export const TURN_INTO: TurnIntoOption[] = [
  { id: 'text', label: 'Texto', icon: 'text_fields', isActive: (e) => e.isActive('paragraph') && !e.isActive('listItem') && !e.isActive('taskItem') && !e.isActive('blockquote'), apply: (e) => { flatten(e); e.chain().focus().clearNodes().setParagraph().run() } },
  { id: 'h1', label: 'Título 1', icon: 'format_h1', isActive: (e) => e.isActive('heading', { level: 1 }), apply: heading(1) },
  { id: 'h2', label: 'Título 2', icon: 'format_h2', isActive: (e) => e.isActive('heading', { level: 2 }), apply: heading(2) },
  { id: 'h3', label: 'Título 3', icon: 'format_h3', isActive: (e) => e.isActive('heading', { level: 3 }), apply: heading(3) },
  { id: 'th1', label: 'Título 1 desplegable', icon: 'arrow_right', isActive: (e) => activeToggleLevel(e) === 1, apply: toggleHeading(1) },
  { id: 'th2', label: 'Título 2 desplegable', icon: 'arrow_right', isActive: (e) => activeToggleLevel(e) === 2, apply: toggleHeading(2) },
  { id: 'th3', label: 'Título 3 desplegable', icon: 'arrow_right', isActive: (e) => activeToggleLevel(e) === 3, apply: toggleHeading(3) },
  { id: 'bullet', label: 'Lista con viñetas', icon: 'format_list_bulleted', isActive: (e) => e.isActive('bulletList'), apply: (e) => { flatten(e); e.chain().focus().toggleBulletList().run() } },
  { id: 'ordered', label: 'Lista numerada', icon: 'format_list_numbered', isActive: (e) => e.isActive('orderedList'), apply: (e) => { flatten(e); e.chain().focus().toggleOrderedList().run() } },
  { id: 'task', label: 'Lista de tareas', icon: 'checklist', isActive: (e) => e.isActive('taskList'), apply: (e) => { flatten(e); e.chain().focus().toggleTaskList().run() } },
  { id: 'quote', label: 'Cita', icon: 'format_quote', isActive: (e) => e.isActive('blockquote'), apply: (e) => { flatten(e); e.chain().focus().toggleBlockquote().run() } },
  { id: 'code', label: 'Bloque de código', icon: 'code', isActive: (e) => e.isActive('codeBlock'), apply: (e) => { flatten(e); e.chain().focus().toggleCodeBlock().run() } },
  { id: 'callout', label: 'Destacado', icon: 'campaign', isActive: (e) => e.isActive('callout'), apply: (e) => { flatten(e); if (e.isActive('callout')) e.chain().focus().lift('callout').run(); else e.chain().focus().setCallout().run() } },
]
