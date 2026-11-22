import type { Editor, Range } from '@tiptap/core'
import { CALLOUT_PRESETS } from '../noteConstants'

export interface SlashActions {
  // Abre el diálogo para pegar la URL de una imagen
  requestImage: () => void
}

export interface SlashItem {
  id: string
  title: string
  description: string
  // Nombre del icono de Material Symbols (o un emoji si empieza por «:»)
  icon: string
  group: string
  keywords: string[]
  run: (ctx: { editor: Editor; range: Range; actions: SlashActions }) => void
}

function chain(editor: Editor, range: Range) {
  return editor.chain().focus().deleteRange(range)
}

// Posición del bloque (párrafo) donde se escribió "/" antes de borrarlo
function blockStart(editor: Editor, range: Range): number {
  return editor.state.doc.resolve(range.from).before()
}

const todayLabel = () => new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date())

export const SLASH_ITEMS: SlashItem[] = [
  {
    id: 'text', title: 'Texto', description: 'Párrafo normal', icon: 'text_fields', group: 'Básicos',
    keywords: ['texto', 'parrafo', 'text', 'paragraph', 'normal'],
    run: ({ editor, range }) => { chain(editor, range).setParagraph().run() },
  },
  {
    id: 'h1', title: 'Título 1', description: 'Título grande de sección', icon: 'format_h1', group: 'Básicos',
    keywords: ['titulo', 'encabezado', 'heading', 'h1', '#'],
    run: ({ editor, range }) => { chain(editor, range).setNode('heading', { level: 1 }).run() },
  },
  {
    id: 'h2', title: 'Título 2', description: 'Título mediano', icon: 'format_h2', group: 'Básicos',
    keywords: ['titulo', 'encabezado', 'heading', 'h2', '##', 'subtitulo'],
    run: ({ editor, range }) => { chain(editor, range).setNode('heading', { level: 2 }).run() },
  },
  {
    id: 'h3', title: 'Título 3', description: 'Título pequeño', icon: 'format_h3', group: 'Básicos',
    keywords: ['titulo', 'encabezado', 'heading', 'h3', '###', 'subtitulo'],
    run: ({ editor, range }) => { chain(editor, range).setNode('heading', { level: 3 }).run() },
  },
  ...([1, 2, 3] as const).map((level): SlashItem => ({
    id: `toggle-h${level}`,
    title: `Título ${level} desplegable`,
    description: 'Un título que oculta o muestra lo que cuelga de él',
    icon: 'arrow_right',
    group: 'Básicos',
    keywords: ['titulo', 'encabezado', 'desplegable', 'toggle', 'heading', 'plegable', `h${level}`, `>${'#'.repeat(level)}`],
    run: ({ editor, range }) => { chain(editor, range).setToggleHeading(level).run() },
  })),
  {
    id: 'bullet', title: 'Lista con viñetas', description: 'Lista sencilla', icon: 'format_list_bulleted', group: 'Listas',
    keywords: ['lista', 'vinetas', 'bullet', 'ul', '-'],
    run: ({ editor, range }) => { chain(editor, range).toggleBulletList().run() },
  },
  {
    id: 'ordered', title: 'Lista numerada', description: 'Lista con números', icon: 'format_list_numbered', group: 'Listas',
    keywords: ['lista', 'numerada', 'numbered', 'ol', '1.'],
    run: ({ editor, range }) => { chain(editor, range).toggleOrderedList().run() },
  },
  {
    id: 'task', title: 'Lista de tareas', description: 'Casillas para marcar', icon: 'checklist', group: 'Listas',
    keywords: ['tareas', 'todo', 'check', 'casilla', 'pendiente', '[]'],
    run: ({ editor, range }) => { chain(editor, range).toggleTaskList().run() },
  },
  {
    id: 'toggle', title: 'Desplegable', description: 'Oculta contenido bajo un título', icon: 'arrow_right', group: 'Listas',
    keywords: ['toggle', 'desplegable', 'plegable', 'acordeon', 'esconder', 'detalles'],
    run: ({ editor, range }) => {
      const start = blockStart(editor, range)
      chain(editor, range)
        .insertContent({
          type: 'details',
          attrs: { open: true },
          content: [
            { type: 'detailsSummary' },
            { type: 'detailsContent', content: [{ type: 'paragraph' }] },
          ],
        })
        .run()
      // El cursor al título del desplegable (details > detailsSummary)
      const node = editor.state.doc.nodeAt(start)
      if (node?.type.name === 'details') editor.chain().focus().setTextSelection(start + 2).run()
    },
  },
  ...CALLOUT_PRESETS.map((preset): SlashItem => ({
    id: `callout-${preset.id}`,
    title: preset.label,
    description: preset.description,
    icon: `:${preset.icon}`,
    group: 'Destacados',
    keywords: ['callout', 'destacado', 'caja', ...preset.keywords],
    run: ({ editor, range }) => { chain(editor, range).setCallout({ icon: preset.icon, tone: preset.tone }).run() },
  })),
  {
    id: 'quote', title: 'Cita', description: 'Texto citado', icon: 'format_quote', group: 'Más bloques',
    keywords: ['cita', 'quote', 'blockquote', 'literal', '>'],
    run: ({ editor, range }) => { chain(editor, range).toggleBlockquote().run() },
  },
  {
    id: 'table', title: 'Tabla', description: 'Filas y columnas', icon: 'table', group: 'Más bloques',
    keywords: ['tabla', 'table', 'columnas', 'filas', 'cuadro'],
    run: ({ editor, range }) => { chain(editor, range).insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run() },
  },
  {
    id: 'divider', title: 'Divisor', description: 'Línea para separar secciones', icon: 'horizontal_rule', group: 'Más bloques',
    keywords: ['divisor', 'linea', 'separador', 'divider', 'hr', '---'],
    run: ({ editor, range }) => { chain(editor, range).setHorizontalRule().run() },
  },
  {
    id: 'code', title: 'Código', description: 'Bloque de código', icon: 'code', group: 'Más bloques',
    keywords: ['codigo', 'code', 'monoespaciado', '```'],
    run: ({ editor, range }) => { chain(editor, range).toggleCodeBlock().run() },
  },
  {
    id: 'image', title: 'Imagen', description: 'Desde una URL (o pega una captura)', icon: 'image', group: 'Más bloques',
    keywords: ['imagen', 'image', 'foto', 'captura', 'url'],
    run: ({ editor, range, actions }) => { chain(editor, range).run(); actions.requestImage() },
  },
  {
    id: 'mention', title: 'Enlazar un tema', description: 'Menciona otro tema con @', icon: 'alternate_email', group: 'Más bloques',
    keywords: ['tema', 'mencion', 'enlace', 'arroba', '@', 'link'],
    run: ({ editor, range }) => { chain(editor, range).insertContent('@').run() },
  },
  {
    id: 'date', title: 'Fecha de hoy', description: 'Inserta la fecha actual', icon: 'event', group: 'Más bloques',
    keywords: ['fecha', 'hoy', 'date', 'today', 'dia'],
    run: ({ editor, range }) => { chain(editor, range).insertContent(`${todayLabel()} `).run() },
  },
]

const normalize = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

export function filterSlashItems(query: string): SlashItem[] {
  const q = normalize(query.trim())
  if (!q) return SLASH_ITEMS
  return SLASH_ITEMS
    .map((item) => {
      const title = normalize(item.title)
      const score = title.startsWith(q) ? 3 : title.includes(q) ? 2 : item.keywords.some((k) => normalize(k).includes(q)) ? 1 : 0
      return { item, score }
    })
    .filter((x) => x.score > 0)
    .sort((a, b) => b.score - a.score)
    .map((x) => x.item)
}
