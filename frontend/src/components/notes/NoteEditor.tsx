import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { EditorContent, useEditor, useEditorState } from '@tiptap/react'
import { fetchNote } from '../../services/notes'
import type { NoteDoc, TopicNote, UserTopic } from '../../types'
import { buildExtensions } from './extensions'
import type { MentionItem } from './extensions/MentionMenu'
import { BubbleToolbar } from './BubbleToolbar'
import { BlockHandle } from './BlockHandle'
import { TableMenu } from './TableMenu'
import { ImageDialog, LinkDialog, LinkMenu } from './LinkTools'
import { currentLinkTarget } from './linkUtils'
import type { LinkTarget } from './linkUtils'
import { Outline } from './Outline'
import { ShortcutsDialog } from './ShortcutsDialog'
import { useAutosave } from './useAutosave'
import type { SaveStatus } from './useAutosave'
import { MOD, compressImage, looksLikeMarkdown, readingMinutes, relativeTime } from './noteUtils'
import './notes.css'

interface Props {
  topic: UserTopic
  topics: UserTopic[]
  noteTopicIds: Set<number>
  onOpenTopic: (topicId: number) => void
  onOpenSidebar: () => void
  onSaved: () => void
}

type Load = { key: string; state: 'error' } | { key: string; state: 'ready'; note: TopicNote }

// Carga los apuntes del tema y monta el editor. Siempre se pide al servidor (nunca de una caché):
// el editor trabaja sobre esa versión y la revisión que devuelve.
export function NoteEditor(props: Props) {
  const [result, setResult] = useState<Load | null>(null)
  const [attempt, setAttempt] = useState(0)
  const topicId = Number(props.topic.topic_id)
  const key = `${topicId}-${attempt}`

  useEffect(() => {
    let cancelled = false
    fetchNote(topicId)
      .then(({ note }) => { if (!cancelled) setResult({ key, state: 'ready', note }) })
      .catch(() => { if (!cancelled) setResult({ key, state: 'error' }) })
    return () => { cancelled = true }
  }, [topicId, key])

  // Mientras no haya respuesta para este tema (o este intento) se muestra el esqueleto
  const load = result?.key === key ? result : null

  if (!load) {
    return (
      <div className="mx-auto max-w-[820px] animate-pulse space-y-4 px-6 py-16 md:pl-14">
        <div className="h-3 w-24 rounded bg-surface-container-high" />
        <div className="h-9 w-2/3 rounded bg-surface-container-high" />
        <div className="h-4 w-full rounded bg-surface-container" />
        <div className="h-4 w-5/6 rounded bg-surface-container" />
        <div className="h-4 w-4/6 rounded bg-surface-container" />
      </div>
    )
  }

  if (load.state === 'error') {
    return (
      <div className="mx-auto max-w-md px-6 py-24 text-center">
        <span className="material-symbols-outlined text-4xl text-error">cloud_off</span>
        <p className="mt-2 font-semibold text-on-surface">No se pudieron cargar los apuntes</p>
        <p className="mt-1 text-sm text-on-surface-variant">Revisa tu conexión e inténtalo de nuevo.</p>
        <button type="button" onClick={() => setAttempt((a) => a + 1)} className="mt-4 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-on-primary">
          Reintentar
        </button>
      </div>
    )
  }

  return <NoteEditorBody key={`${topicId}-${attempt}`} {...props} note={load.note} />
}

const STATUS: Record<SaveStatus, { label: string; icon: string; cls: string }> = {
  saved: { label: 'Guardado', icon: 'cloud_done', cls: 'text-on-surface-variant' },
  dirty: { label: 'Sin guardar…', icon: 'edit', cls: 'text-on-surface-variant' },
  saving: { label: 'Guardando…', icon: 'sync', cls: 'text-on-surface-variant' },
  error: { label: 'No se pudo guardar · reintentando', icon: 'cloud_off', cls: 'text-error' },
  conflict: { label: 'Conflicto de edición', icon: 'warning', cls: 'text-tertiary' },
}

function slugify(text: string): string {
  return text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60) || 'apuntes'
}

function NoteEditorBody({ topic, topics, noteTopicIds, note, onOpenTopic, onOpenSidebar, onSaved }: Props & { note: TopicNote }) {
  const topicId = Number(topic.topic_id)
  const editorRef = useRef<Editor | null>(null)
  const [linkTarget, setLinkTarget] = useState<LinkTarget | null>(null)
  const [imageDialog, setImageDialog] = useState(false)
  const [shortcuts, setShortcuts] = useState(false)
  const [exportOpen, setExportOpen] = useState(false)
  const [notice, setNotice] = useState<string | null>(null)
  const [outlineOpen, setOutlineOpen] = useState(() => readPref('notes_outline', true))
  const [wide, setWide] = useState(() => readPref('notes_wide', false))
  const exportRef = useRef<HTMLDivElement>(null)
  const autosaveRef = useRef<ReturnType<typeof useAutosave> | null>(null)

  // Las funciones del editor leen siempre lo último a través de refs (el editor se crea una sola vez)
  const topicsRef = useRef({ topics, noteTopicIds, topicId })
  useEffect(() => { topicsRef.current = { topics, noteTopicIds, topicId } })
  const onOpenTopicRef = useRef(onOpenTopic)
  useEffect(() => { onOpenTopicRef.current = onOpenTopic })

  const showNotice = useCallback((text: string) => {
    setNotice(text)
    window.setTimeout(() => setNotice((cur) => (cur === text ? null : cur)), 4500)
  }, [])

  const insertImages = useCallback(async (files: File[], at?: number) => {
    const ed = editorRef.current
    if (!ed) return
    for (const file of files) {
      const src = await compressImage(file)
      if (!src) { showNotice('Esa imagen es demasiado grande o no se pudo leer. Prueba con una captura más pequeña.'); continue }
      const chain = ed.chain().focus()
      if (at !== undefined) chain.insertContentAt(at, { type: 'image', attrs: { src } }).run()
      else chain.setImage({ src }).run()
    }
  }, [showNotice])

  const extensions = useMemo(() => buildExtensions({
    actions: { requestImage: () => setImageDialog(true) },
    getMentionItems: (query): MentionItem[] => {
      const { topics: all, noteTopicIds: withNotes, topicId: current } = topicsRef.current
      const q = query.trim().toLowerCase()
      return all
        .filter((t) => Number(t.topic_id) !== current)
        .filter((t) => !q || t.title.toLowerCase().includes(q) || String(t.topic_number) === q || `tema ${t.topic_number}`.includes(q))
        .slice(0, 8)
        .map((t) => ({ id: Number(t.topic_id), label: `T${t.topic_number} · ${t.title}`, hint: t.category, hasNote: withNotes.has(Number(t.topic_id)) }))
    },
  }), [])

  const instance = useEditor({
    extensions,
    content: (note.content ?? undefined) as NoteDoc | undefined,
    editorProps: {
      attributes: { spellcheck: 'true', lang: 'es', 'aria-label': 'Apuntes del tema' },
      handleKeyDown: (_view, event) => {
        const mod = event.metaKey || event.ctrlKey
        const ed = editorRef.current
        if (!mod || !ed) return false
        const key = event.key.toLowerCase()
        if (key === 'k') {
          const target = currentLinkTarget(ed)
          if (!target) return false // sin selección: lo gestiona el buscador de la página
          event.preventDefault()
          setLinkTarget(target)
          return true
        }
        if (key === 's') {
          event.preventDefault()
          void autosaveRef.current?.saveNow()
          return true
        }
        return false
      },
      handleClick: (_view, _pos, event) => {
        const el = event.target as HTMLElement
        const mention = el.closest('[data-type="mention"]')
        if (mention) {
          onOpenTopicRef.current(Number(mention.getAttribute('data-id')))
          return true
        }
        const link = el.closest('a[href]')
        if (link && (event.metaKey || event.ctrlKey)) {
          window.open(link.getAttribute('href') ?? '', '_blank', 'noopener,noreferrer')
          return true
        }
        return false
      },
      handlePaste: (_view, event) => {
        const ed = editorRef.current
        if (!ed) return false
        const images = Array.from(event.clipboardData?.files ?? []).filter((f) => f.type.startsWith('image/'))
        if (images.length > 0) {
          event.preventDefault()
          void insertImages(images)
          return true
        }
        const text = event.clipboardData?.getData('text/plain') ?? ''
        const html = event.clipboardData?.getData('text/html') ?? ''
        // Texto en Markdown (p. ej. de ChatGPT u Obsidian) → se convierte en bloques
        if (!html && !ed.isActive('codeBlock') && looksLikeMarkdown(text)) {
          event.preventDefault()
          ed.commands.insertContent(text, { contentType: 'markdown' })
          return true
        }
        return false
      },
      handleDrop: (view, event) => {
        const images = Array.from(event.dataTransfer?.files ?? []).filter((f) => f.type.startsWith('image/'))
        if (images.length === 0) return false
        event.preventDefault()
        const coords = view.posAtCoords({ left: event.clientX, top: event.clientY })
        void insertImages(images, coords?.pos)
        return true
      },
    },
    onUpdate: () => autosaveRef.current?.markDirty(),
  })

  // La instancia viva (en desarrollo React monta dos veces y la primera se destruye): los manejadores
  // de editorProps la leen por ref y las barras flotantes reciben siempre `editor`
  const editor = instance
  useEffect(() => {
    editorRef.current = instance
    // Solo en desarrollo: permite inspeccionar el editor desde la consola y las pruebas del navegador
    if (import.meta.env.DEV) (window as unknown as { __noteEditor?: Editor | null }).__noteEditor = instance
  }, [instance])

  const autosave = useAutosave({
    editor: instance,
    topicId,
    initialRevision: note.revision,
    initialUpdatedAt: note.updated_at,
    onSaved,
  })
  useEffect(() => { autosaveRef.current = autosave })

  // Cerrar el menú de exportar al hacer clic fuera
  useEffect(() => {
    if (!exportOpen) return
    function onDown(e: MouseEvent) { if (!exportRef.current?.contains(e.target as Element)) setExportOpen(false) }
    document.addEventListener('mousedown', onDown)
    return () => document.removeEventListener('mousedown', onDown)
  }, [exportOpen])

  const stats = useEditorState({
    editor: instance,
    selector: ({ editor: e }) => ({
      words: (e?.storage.characterCount?.words() as number | undefined) ?? 0,
      canUndo: e?.can().undo() ?? false,
      canRedo: e?.can().redo() ?? false,
    }),
  })

  function togglePref(key: string, value: boolean, set: (v: boolean) => void) {
    set(value)
    try { localStorage.setItem(key, value ? '1' : '0') } catch { /* sin almacenamiento */ }
  }

  function markdownText(): string {
    return `# Tema ${topic.topic_number}: ${topic.title}\n\n${editorRef.current?.getMarkdown() ?? ''}\n`
  }

  function downloadMarkdown() {
    const blob = new Blob([markdownText()], { type: 'text/markdown;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `tema-${topic.topic_number}-${slugify(topic.title)}.md`
    a.click()
    URL.revokeObjectURL(url)
    setExportOpen(false)
  }

  async function copyMarkdown() {
    try {
      await navigator.clipboard.writeText(markdownText())
      showNotice('Apuntes copiados como Markdown')
    } catch {
      showNotice('No se pudo copiar al portapapeles')
    }
    setExportOpen(false)
  }

  const status = STATUS[autosave.status]
  const words = stats.words

  return (
    <div className={`note-editor ${wide ? 'is-wide' : ''}`}>
      {/* Barra superior */}
      <div className="no-print sticky top-[6.25rem] z-20 border-b border-outline-variant/40 bg-surface/90 backdrop-blur md:top-0">
        <div className="flex items-center gap-1.5 px-3 py-2 md:px-5">
          <button type="button" onClick={onOpenSidebar} className="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high lg:hidden">
            <span className="material-symbols-outlined text-[20px]">menu_open</span>
            Temas
          </button>
          <span className="hidden min-w-0 truncate text-sm text-on-surface-variant lg:block">
            Apuntes <span className="mx-1 opacity-50">/</span> {topic.category ?? 'Sin bloque'} <span className="mx-1 opacity-50">/</span>
            <span className="font-semibold text-on-surface">Tema {topic.topic_number}</span>
          </span>

          <div className="ml-auto flex items-center gap-1">
            <span
              className={`mr-1 hidden items-center gap-1 text-xs font-medium sm:flex ${status.cls}`}
              title={autosave.savedAt ? `Última vez guardado: ${relativeTime(autosave.savedAt)}` : undefined}
              aria-live="polite"
            >
              <span className={`material-symbols-outlined text-[16px] ${autosave.status === 'saving' ? 'animate-spin' : ''}`}>{status.icon}</span>
              {status.label}
            </span>
            <ToolButton icon="undo" label={`Deshacer (${MOD}+Z)`} disabled={!stats.canUndo} onClick={() => editor?.chain().focus().undo().run()} />
            <ToolButton icon="redo" label={`Rehacer (${MOD}+Shift+Z)`} disabled={!stats.canRedo} onClick={() => editor?.chain().focus().redo().run()} />
            <ToolButton
              icon="toc"
              label={outlineOpen ? 'Ocultar índice' : 'Mostrar índice'}
              active={outlineOpen}
              className="hidden xl:flex"
              onClick={() => togglePref('notes_outline', !outlineOpen, setOutlineOpen)}
            />
            <ToolButton
              icon={wide ? 'close_fullscreen' : 'open_in_full'}
              label={wide ? 'Ancho normal' : 'Ancho completo'}
              active={wide}
              className="hidden md:flex"
              onClick={() => togglePref('notes_wide', !wide, setWide)}
            />
            <div ref={exportRef} className="relative">
              <ToolButton icon="ios_share" label="Exportar" active={exportOpen} onClick={() => setExportOpen((v) => !v)} />
              {exportOpen && (
                <div className="absolute right-0 top-full z-30 mt-1 w-60 rounded-xl border border-outline-variant/60 bg-white p-1.5 shadow-xl">
                  <MenuItem icon="download" label="Descargar como Markdown" onClick={downloadMarkdown} />
                  <MenuItem icon="content_copy" label="Copiar como Markdown" onClick={() => void copyMarkdown()} />
                  <MenuItem icon="print" label="Imprimir / guardar como PDF" onClick={() => { setExportOpen(false); window.setTimeout(() => window.print(), 50) }} />
                </div>
              )}
            </div>
            <ToolButton icon="keyboard" label="Atajos y trucos" onClick={() => setShortcuts(true)} />
          </div>
        </div>

        {/* Formato rápido en móvil: no hay barra de selección fiable con el teclado en pantalla */}
        {editor && <MobileToolbar editor={editor} />}
      </div>

      {/* Aviso de conflicto */}
      {autosave.status === 'conflict' && (
        <div className="no-print mx-auto mt-4 max-w-[820px] rounded-xl border border-tertiary/40 bg-tertiary-fixed/60 p-4 text-sm text-on-tertiary-fixed md:ml-14">
          <p className="font-semibold">Estos apuntes se han modificado desde otra ventana o dispositivo.</p>
          <p className="mt-0.5 text-on-tertiary-fixed-variant">Elige qué versión conservar: no se guardará nada más hasta que lo decidas.</p>
          <div className="mt-3 flex flex-wrap gap-2">
            <button type="button" onClick={autosave.loadServerVersion} className="rounded-lg bg-white px-3 py-1.5 font-semibold text-on-surface shadow-sm hover:bg-surface-container-lowest">
              Cargar la versión guardada
            </button>
            <button type="button" onClick={autosave.keepMine} className="rounded-lg bg-tertiary px-3 py-1.5 font-semibold text-on-tertiary hover:opacity-90">
              Conservar la mía
            </button>
          </div>
        </div>
      )}

      <div className="flex justify-center gap-10 px-4 md:px-6 xl:px-8">
        <div className="notes-printable w-full min-w-0 max-w-[820px] pb-10 md:pl-12" style={wide ? { maxWidth: 'none' } : undefined}>
          {/* Cabecera del documento */}
          <header className="note-doc-header pb-4 pt-8 md:pt-12">
            <p className="text-xs font-bold uppercase tracking-wider text-primary">
              Tema {topic.topic_number}{topic.category ? ` · ${topic.category}` : ''}
            </p>
            <h1 className="mt-1 font-headline text-3xl font-extrabold leading-tight tracking-tight text-on-surface md:text-4xl">{topic.title}</h1>
            <p className="mt-2 text-xs text-on-surface-variant">
              {words} {words === 1 ? 'palabra' : 'palabras'}
              {words > 0 && <> · {readingMinutes(words)} min de lectura</>}
              {autosave.savedAt && <> · editado {relativeTime(autosave.savedAt)}</>}
            </p>
          </header>

          {instance && <EditorContent editor={instance} />}
          {/* Un clic en el hueco bajo el texto lleva el cursor al final, como en Notion */}
          <div className="no-print h-24 cursor-text" onClick={() => instance?.chain().focus('end').run()} />
        </div>

        {outlineOpen && editor && (
          <aside className="no-print sticky top-16 hidden h-[calc(100vh-5rem)] w-56 shrink-0 overflow-y-auto pt-12 xl:block">
            <p className="mb-2 px-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">En esta página</p>
            <Outline editor={editor} />
          </aside>
        )}
      </div>

      {editor && (
        <>
          {!linkTarget && <BubbleToolbar editor={editor} onLink={() => { const t = currentLinkTarget(editor); if (t) setLinkTarget(t) }} />}
          <LinkMenu editor={editor} onEdit={() => { const t = currentLinkTarget(editor); if (t) setLinkTarget(t) }} />
          <TableMenu editor={editor} />
          <BlockHandle editor={editor} />
        </>
      )}

      {editor && linkTarget && <LinkDialog editor={editor} target={linkTarget} onClose={() => setLinkTarget(null)} />}
      {editor && imageDialog && (
        <ImageDialog
          onClose={() => { setImageDialog(false); editor.commands.focus() }}
          onSubmit={(url) => { editor.chain().focus().setImage({ src: url }).run(); setImageDialog(false) }}
        />
      )}
      {shortcuts && <ShortcutsDialog onClose={() => setShortcuts(false)} />}

      {notice && (
        <div role="status" className="no-print fixed bottom-24 left-1/2 z-[80] -translate-x-1/2 rounded-xl bg-inverse-surface px-4 py-2.5 text-sm font-medium text-inverse-on-surface shadow-xl">
          {notice}
        </div>
      )}
    </div>
  )
}

function readPref(key: string, fallback: boolean): boolean {
  try {
    const v = localStorage.getItem(key)
    return v === null ? fallback : v === '1'
  } catch {
    return fallback
  }
}

function ToolButton({ icon, label, onClick, disabled, active, className = '' }: {
  icon: string; label: string; onClick: () => void; disabled?: boolean; active?: boolean; className?: string
}) {
  return (
    <button
      type="button"
      title={label}
      aria-label={label}
      disabled={disabled}
      onClick={onClick}
      className={`flex h-9 w-9 items-center justify-center rounded-lg transition-colors disabled:opacity-30 ${active ? 'bg-primary-fixed text-primary' : 'text-on-surface-variant hover:bg-surface-container-high hover:text-on-surface'} ${className}`}
    >
      <span className="material-symbols-outlined text-[20px]">{icon}</span>
    </button>
  )
}

function MenuItem({ icon, label, onClick }: { icon: string; label: string; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high">
      <span className="material-symbols-outlined text-[18px] text-on-surface-variant">{icon}</span>
      {label}
    </button>
  )
}

// Fila de formato rápido solo en pantallas pequeñas
function MobileToolbar({ editor }: { editor: Editor }) {
  const s = useEditorState({
    editor,
    selector: ({ editor: e }) => ({
      bold: e.isActive('bold'), italic: e.isActive('italic'), underline: e.isActive('underline'),
      h1: e.isActive('heading', { level: 1 }), h2: e.isActive('heading', { level: 2 }),
      bullet: e.isActive('bulletList'), task: e.isActive('taskList'), ordered: e.isActive('orderedList'),
    }),
  })
  const c = () => editor.chain().focus()
  const items: { icon?: string; text?: string; label: string; active?: boolean; run: () => void }[] = [
    { icon: 'add', label: 'Insertar bloque', run: () => { c().insertContent('/').run() } },
    { text: 'B', label: 'Negrita', active: s.bold, run: () => c().toggleBold().run() },
    { text: 'I', label: 'Cursiva', active: s.italic, run: () => c().toggleItalic().run() },
    { text: 'U', label: 'Subrayado', active: s.underline, run: () => c().toggleUnderline().run() },
    { text: 'H1', label: 'Título 1', active: s.h1, run: () => c().toggleHeading({ level: 1 }).run() },
    { text: 'H2', label: 'Título 2', active: s.h2, run: () => c().toggleHeading({ level: 2 }).run() },
    { icon: 'format_list_bulleted', label: 'Viñetas', active: s.bullet, run: () => c().toggleBulletList().run() },
    { icon: 'format_list_numbered', label: 'Numerada', active: s.ordered, run: () => c().toggleOrderedList().run() },
    { icon: 'checklist', label: 'Tareas', active: s.task, run: () => c().toggleTaskList().run() },
    { icon: 'format_indent_increase', label: 'Sangrar', run: () => { if (!c().sinkListItem('listItem').run()) c().sinkListItem('taskItem').run() } },
    { icon: 'format_indent_decrease', label: 'Reducir sangría', run: () => { if (!c().liftListItem('listItem').run()) c().liftListItem('taskItem').run() } },
  ]
  return (
    <div className="flex items-center gap-0.5 overflow-x-auto border-t border-outline-variant/30 px-2 py-1 md:hidden" onMouseDown={(e) => e.preventDefault()}>
      {items.map((it) => (
        <button
          key={it.label}
          type="button"
          aria-label={it.label}
          onClick={it.run}
          className={`flex h-9 min-w-9 shrink-0 items-center justify-center rounded-lg px-2 text-sm font-bold ${it.active ? 'bg-primary-fixed text-primary' : 'text-on-surface-variant active:bg-surface-container-high'}`}
        >
          {it.icon ? <span className="material-symbols-outlined text-[20px]">{it.icon}</span> : it.text}
        </button>
      ))}
    </div>
  )
}
