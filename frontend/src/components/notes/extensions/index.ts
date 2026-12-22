import { Extension, mergeAttributes } from '@tiptap/core'
import { Plugin } from '@tiptap/pm/state'
import type { AnyExtension } from '@tiptap/core'
import StarterKit from '@tiptap/starter-kit'
import { CharacterCount, Placeholder } from '@tiptap/extensions'
import { TaskItem, TaskList } from '@tiptap/extension-list'
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table'
import { Details, DetailsContent, DetailsSummary } from '@tiptap/extension-details'
import { Color, TextStyle } from '@tiptap/extension-text-style'
import Highlight from '@tiptap/extension-highlight'
import Mention from '@tiptap/extension-mention'
import Suggestion from '@tiptap/suggestion'
import Typography from '@tiptap/extension-typography'
import TextAlign from '@tiptap/extension-text-align'
import Image from '@tiptap/extension-image'
import Subscript from '@tiptap/extension-subscript'
import Superscript from '@tiptap/extension-superscript'
import { Markdown } from '@tiptap/markdown'
import { Callout } from './Callout'
import { NoteLink } from './NoteLink'
import { ToggleHeading, ToggleHeadingContent, ToggleHeadingSummary } from './ToggleHeading'
import { FailureCard } from './FailureCard'
import { BlockShortcuts } from './blockCommands'
import { MentionMenu } from './MentionMenu'
import type { MentionItem } from './MentionMenu'
import { SlashMenu } from './SlashMenu'
import { filterSlashItems } from './slashItems'
import type { SlashActions, SlashItem } from './slashItems'
import { createSuggestionRenderer } from './suggestionPopup'

export interface NoteExtensionOptions {
  // Temas enlazables con "@" (se leen en cada pulsación para tener siempre la lista al día)
  getMentionItems: (query: string) => MentionItem[]
  actions: SlashActions
}

// Al exportar a Markdown, un desplegable pasa a <details> (lo entienden GitHub, Obsidian y la mayoría de visores)
const NoteDetails = Details.extend({
  renderMarkdown(node, helpers) {
    const children = node.content ?? []
    const summary = children.find((c) => c.type === 'detailsSummary')
    const body = children.find((c) => c.type === 'detailsContent')
    const title = helpers.renderChildren(summary?.content ?? [], '')
    const content = helpers.renderChildren(body?.content ?? [], '\n\n')
    return `<details>\n<summary>${title}</summary>\n\n${content}\n\n</details>`
  },
})

// Una mención de tema se exporta como texto plano (@T2 · La Corona…)
const NoteMention = Mention.extend({
  renderMarkdown(node) {
    return `@${node.attrs?.label ?? node.attrs?.id ?? ''}`
  },
})

// Menú "/" para insertar bloques
const SlashCommand = (actions: SlashActions) => Extension.create({
  name: 'slashCommand',

  addProseMirrorPlugins() {
    return [
      Suggestion<SlashItem, SlashItem>({
        editor: this.editor,
        char: '/',
        startOfLine: false,
        // Permite buscar con varias palabras ("/lista de tareas"); sin resultados el menú se oculta solo
        allowSpaces: true,
        // Solo tras un espacio o al principio del bloque: así "y/o" o una URL no abren el menú
        allowedPrefixes: [' '],
        items: ({ query }) => filterSlashItems(query),
        command: ({ editor, range, props }) => props.run({ editor, range, actions }),
        render: createSuggestionRenderer<SlashItem, SlashItem>(SlashMenu),
      }),
    ]
  },
})

// Texto del marcador de posición según el bloque donde esté el cursor
function placeholderFor(typeName: string, level: number | undefined, parentName: string | undefined, parentLevel?: number): string {
  if (typeName === 'heading') return `Título ${level ?? 1}`
  if (typeName === 'toggleHeadingSummary') return `Título ${parentLevel ?? 1} desplegable`
  if (parentName === 'toggleHeadingContent') return 'Escribe aquí lo que cuelga de este título'
  if (typeName === 'detailsSummary') return 'Título del desplegable'
  if (parentName === 'failureCard') return 'Anota por qué fallaste o un truco para no volver a hacerlo…'
  if (parentName === 'tableCell' || parentName === 'tableHeader') return ''
  if (parentName === 'listItem' || parentName === 'taskItem') return 'Elemento de la lista'
  return "Escribe «/» para ver los comandos o «@» para enlazar un tema"
}

// Extensiones del documento (las mismas en el editor y en las previsualizaciones de solo lectura)
function documentExtensions(): AnyExtension[] {
  return [
    StarterKit.configure({
      heading: { levels: [1, 2, 3] },
      dropcursor: { color: '#6063ee', width: 2 },
      link: {
        openOnClick: false,
        autolink: true,
        linkOnPaste: true,
        defaultProtocol: 'https',
        protocols: ['mailto', 'tel'],
        HTMLAttributes: { rel: 'noopener noreferrer nofollow', target: '_blank' },
      },
    }),
    CharacterCount,
    TaskList,
    TaskItem.configure({ nested: true }),
    Table.configure({ resizable: true, lastColumnResizable: false, cellMinWidth: 80 }),
    TableRow,
    TableHeader,
    TableCell,
    NoteDetails.configure({ persist: true, openWithoutDelay: true, HTMLAttributes: { class: 'note-details' } }),
    DetailsSummary,
    DetailsContent,
    TextStyle,
    Color,
    Highlight.configure({ multicolor: true }),
    Typography,
    TextAlign.configure({ types: ['heading', 'paragraph'] }),
    Image.configure({ allowBase64: true }),
    Subscript,
    Superscript,
    Callout,
    FailureCard,
    NoteLink,
    ToggleHeading,
    ToggleHeadingSummary,
    ToggleHeadingContent,
  ]
}

// Extensiones del editor: lo anterior más los menús "/" y "@", los atajos de bloque y el Markdown
export function buildExtensions(options: NoteExtensionOptions): AnyExtension[] {
  return [
    ...documentExtensions(),
    Placeholder.configure({
      includeChildren: true,
      showOnlyCurrent: true,
      placeholder: ({ node, editor, pos }) => {
        const $pos = editor.state.doc.resolve(Math.min(pos + 1, editor.state.doc.content.size))
        const parent = $pos.depth > 0 ? $pos.node($pos.depth - 1) : null
        return placeholderFor(node.type.name, node.attrs.level as number | undefined, parent?.type.name, parent?.attrs.level as number | undefined)
      },
    }),
    BlockShortcuts,
    SlashCommand(options.actions),
    NoteMention.configure({
      HTMLAttributes: { class: 'note-mention' },
      renderText: ({ node }) => `@${node.attrs.label ?? node.attrs.id}`,
      renderHTML: ({ options: opts, node }) => [
        'span',
        mergeAttributes({ 'data-type': 'mention' }, opts.HTMLAttributes, { 'data-id': node.attrs.id, 'data-label': node.attrs.label }),
        `@${node.attrs.label ?? node.attrs.id}`,
      ],
      suggestion: {
        char: '@',
        items: ({ query }) => options.getMentionItems(query),
        render: createSuggestionRenderer<MentionItem, { id: string; label: string }>(MentionMenu),
      },
    }),
    Markdown,
  ]
}

// Extensiones para mostrar un fragmento sin editarlo (previsualización de un enlace, selector de destino)
// En un editor de solo lectura ProseMirror se queda el mousedown (lo cancela y lleva la selección en su
// estado), pero al no ser editable no la pinta en el navegador: arrastrar no seleccionaba nada. Así la
// selección vuelve a ser la nativa, que es la que leen el selector de enlaces y la previsualización.
const NativeSelectionWhenReadOnly = Extension.create({
  name: 'nativeSelectionWhenReadOnly',
  addProseMirrorPlugins() {
    return [
      new Plugin({
        props: {
          handleDOMEvents: {
            mousedown: (view, event) => {
              if (view.editable || event.button !== 0) return false
              // Clics en controles del documento (flechas de desplegables…): que los gestione el editor
              if ((event.target as HTMLElement).closest?.('button, a, input, label')) return false
              return true
            },
          },
        },
      }),
    ]
  },
})

export function buildReadOnlyExtensions(): AnyExtension[] {
  return [
    ...documentExtensions(),
    NativeSelectionWhenReadOnly,
    Mention.configure({
      HTMLAttributes: { class: 'note-mention' },
      renderText: ({ node }) => `@${node.attrs.label ?? node.attrs.id}`,
      renderHTML: ({ options: opts, node }) => [
        'span',
        mergeAttributes({ 'data-type': 'mention' }, opts.HTMLAttributes, { 'data-id': node.attrs.id, 'data-label': node.attrs.label }),
        `@${node.attrs.label ?? node.attrs.id}`,
      ],
    }),
  ]
}

