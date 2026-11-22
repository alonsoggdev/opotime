import type { Editor } from '@tiptap/core'

// Opciones de «Convertir en» (también las usa el menú del bloque)
export interface TurnIntoOption {
  id: string
  label: string
  icon: string
  isActive: (editor: Editor) => boolean
  apply: (editor: Editor) => void
}

export const TURN_INTO: TurnIntoOption[] = [
  { id: 'text', label: 'Texto', icon: 'text_fields', isActive: (e) => e.isActive('paragraph') && !e.isActive('listItem') && !e.isActive('taskItem') && !e.isActive('blockquote'), apply: (e) => { e.chain().focus().clearNodes().setParagraph().run() } },
  { id: 'h1', label: 'Título 1', icon: 'format_h1', isActive: (e) => e.isActive('heading', { level: 1 }), apply: (e) => { e.chain().focus().clearNodes().setNode('heading', { level: 1 }).run() } },
  { id: 'h2', label: 'Título 2', icon: 'format_h2', isActive: (e) => e.isActive('heading', { level: 2 }), apply: (e) => { e.chain().focus().clearNodes().setNode('heading', { level: 2 }).run() } },
  { id: 'h3', label: 'Título 3', icon: 'format_h3', isActive: (e) => e.isActive('heading', { level: 3 }), apply: (e) => { e.chain().focus().clearNodes().setNode('heading', { level: 3 }).run() } },
  { id: 'bullet', label: 'Lista con viñetas', icon: 'format_list_bulleted', isActive: (e) => e.isActive('bulletList'), apply: (e) => { e.chain().focus().toggleBulletList().run() } },
  { id: 'ordered', label: 'Lista numerada', icon: 'format_list_numbered', isActive: (e) => e.isActive('orderedList'), apply: (e) => { e.chain().focus().toggleOrderedList().run() } },
  { id: 'task', label: 'Lista de tareas', icon: 'checklist', isActive: (e) => e.isActive('taskList'), apply: (e) => { e.chain().focus().toggleTaskList().run() } },
  { id: 'quote', label: 'Cita', icon: 'format_quote', isActive: (e) => e.isActive('blockquote'), apply: (e) => { e.chain().focus().toggleBlockquote().run() } },
  { id: 'code', label: 'Bloque de código', icon: 'code', isActive: (e) => e.isActive('codeBlock'), apply: (e) => { e.chain().focus().toggleCodeBlock().run() } },
  { id: 'callout', label: 'Destacado', icon: 'campaign', isActive: (e) => e.isActive('callout'), apply: (e) => { if (e.isActive('callout')) e.chain().focus().lift('callout').run(); else e.chain().focus().setCallout().run() } },
]
