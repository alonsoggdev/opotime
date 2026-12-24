import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { EditorContent, useEditor, useEditorState } from '@tiptap/react'
import { fetchNote, saveNote } from '../../services/notes'
import { fetchAnnex, saveAnnexContent } from '../../services/annexes'
import type { Annex, AnnexSummary, NoteDoc, NoteLinkAttrs, NoteRef, NoteSummary, UserTopic } from '../../types'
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
import type { SaveFn, SaveStatus } from './useAutosave'
import { AnnexHeader } from './AnnexHeader'
import { NoteLinkPicker } from './NoteLinkPicker'
import { NoteLinkPreview } from './NoteLinkPreview'
import { findQuote } from './noteAnchors'
import { FailureProgressContext, learnedBlocks, removeLearnedBlocks } from './failureProgress'
import type { ProgressMap } from './failureProgress'
import { MOD, compressImage, looksLikeMarkdown, readingMinutes, relativeTime } from './noteUtils'
import './notes.css'

interface Props {
  // Documento abierto: el apunte de un tema o un anexo
  doc: NoteRef
  topics: UserTopic[]
  annexes: AnnexSummary[]
  notes: NoteSummary[]
  sidebarOpen: boolean
  onToggleSidebar: () => void
  onOpenDoc: (ref: NoteRef, jump?: NoteLinkAttrs) => void
  onOpenDrawer: () => void
  onSaved: () => void
  // Fragmento al que saltar al abrir el documento (viene de un enlace entre apuntes)
  jump: NoteLinkAttrs | null
  onJumpDone: () => void
  onAnnexDeleted: () => void
}

// Lo que necesita el editor de cualquiera de los dos tipos de documento
interface Loaded {
  content: NoteDoc | null
  revision: number
  updated_at: string | null
  word_count: number
  annex: Annex | null
  // Cómo va cada pregunta fallada que hay en el documento
  progress: ProgressMap
}

async function fetchDoc(doc: NoteRef): Promise<Loaded> {
  if (doc.kind === 'topic') {
    const { note, failure_progress } = await fetchNote(doc.id)
    return { content: note.content, revision: note.revision, updated_at: note.updated_at, word_count: note.word_count, annex: null, progress: failure_progress ?? {} }
  }
  const { annex } = await fetchAnnex(doc.id)
  return { content: annex.content, revision: annex.revision, updated_at: annex.updated_at, word_count: annex.word_count, annex, progress: {} }
}

type Load = { key: string; state: 'error' } | { key: string; state: 'ready'; loaded: Loaded }

// Carga el documento y monta el editor. Siempre se pide al servidor (nunca de una caché):
// el editor trabaja sobre esa versión y la revisión que devuelve.
export function NoteEditor(props: Props) {
  const [result, setResult] = useState<Load | null>(null)
  const [attempt, setAttempt] = useState(0)
  const { kind, id } = props.doc
  const key = `${kind}-${id}-${attempt}`

  useEffect(() => {
    let cancelled = false
    fetchDoc({ kind, id })
      .then((loaded) => { if (!cancelled) setResult({ key, state: 'ready', loaded }) })
      .catch(() => { if (!cancelled) setResult({ key, state: 'error' }) })
    return () => { cancelled = true }
  }, [kind, id, key])

  // Mientras no haya respuesta para este documento (o este intento) se muestra el esqueleto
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
        <p className="mt-2 font-semibold text-on-surface">No se pudo cargar el documento</p>
        <p className="mt-1 text-sm text-on-surface-variant">Revisa tu conexión e inténtalo de nuevo.</p>
        <button type="button" onClick={() => setAttempt((a) => a + 1)} className="mt-4 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-on-primary">
          Reintentar
        </button>
      </div>
    )
  }

  return <NoteEditorBody key={key} {...props} loaded={load.loaded} />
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

// Datos de un enlace entre apuntes leídos del elemento del texto
function linkAttrsFrom(el: Element): NoteLinkAttrs {
  return {
    kind: el.getAttribute('data-kind') === 'annex' ? 'annex' : 'topic',
    id: Number(el.getAttribute('data-id')) || 0,
    quote: el.getAttribute('data-quote') ?? '',
    prefix: el.getAttribute('data-prefix') ?? '',
    suffix: el.getAttribute('data-suffix') ?? '',
  }
}

interface PreviewState {
  attrs: NoteLinkAttrs
  el: HTMLElement
  // Abierta con un clic/toque: no se cierra al sacar el ratón
  pinned: boolean
}

function NoteEditorBody({ doc, topics, annexes, notes, loaded, sidebarOpen, onToggleSidebar, onOpenDoc, onOpenDrawer, onSaved, jump, onJumpDone, onAnnexDeleted }: Props & { loaded: Loaded }) {
  const topic = doc.kind === 'topic' ? topics.find((t) => Number(t.topic_id) === doc.id) ?? null : null
  const annex = loaded.annex
  const annexParent = annex?.topic_id ? topics.find((t) => Number(t.topic_id) === annex.topic_id) ?? null : null
  const docTitle = topic ? topic.title : annex?.title ?? 'Documento'
  const exportTitle = topic ? `Tema ${topic.topic_number}: ${topic.title}` : docTitle
  const editorRef = useRef<Editor | null>(null)
  const [linkTarget, setLinkTarget] = useState<LinkTarget | null>(null)
  const [imageDialog, setImageDialog] = useState(false)
  const [picker, setPicker] = useState<{ from: number; to: number; text: string } | null>(null)
  const [preview, setPreview] = useState<PreviewState | null>(null)
  const openTimer = useRef<number | undefined>(undefined)
  const closeTimer = useRef<number | undefined>(undefined)
  const [shortcuts, setShortcuts] = useState(false)
  const [exportOpen, setExportOpen] = useState(false)
  const [notice, setNotice] = useState<string | null>(null)
  const [outlineOpen, setOutlineOpen] = useState(() => readPref('notes_outline', true))
  const [wide, setWide] = useState(() => readPref('notes_wide', false))
  const exportRef = useRef<HTMLDivElement>(null)
  const autosaveRef = useRef<ReturnType<typeof useAutosave> | null>(null)

  // Las funciones del editor leen siempre lo último a través de refs (el editor se crea una sola vez)
  const lookup = useRef({ topics, annexes, notes, doc })
  useEffect(() => { lookup.current = { topics, annexes, notes, doc } })
  const onOpenDocRef = useRef(onOpenDoc)
  useEffect(() => { onOpenDocRef.current = onOpenDoc })

  // Previsualización de enlaces: se abre con una pequeña espera al pasar el ratón y al instante con un clic o un toque
  const openPreview = useCallback((el: HTMLElement, pinned: boolean) => {
    window.clearTimeout(closeTimer.current)
    window.clearTimeout(openTimer.current)
    const show = () => setPreview((cur) => (cur && cur.el === el ? { ...cur, pinned: cur.pinned || pinned } : { attrs: linkAttrsFrom(el), el, pinned }))
    if (pinned) show(); else openTimer.current = window.setTimeout(show, 350)
  }, [])
  const closePreviewSoon = useCallback(() => {
    window.clearTimeout(openTimer.current)
    window.clearTimeout(closeTimer.current)
    closeTimer.current = window.setTimeout(() => setPreview((cur) => (cur?.pinned ? cur : null)), 280)
  }, [])
  const keepPreview = useCallback(() => window.clearTimeout(closeTimer.current), [])
  useEffect(() => () => {
    window.clearTimeout(openTimer.current)
    window.clearTimeout(closeTimer.current)
  }, [])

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
      const { topics: allTopics, annexes: allAnnexes, notes: all, doc: current } = lookup.current
      const withNotes = new Set(all.map((n) => n.topic_id))
      const q = query.trim().toLowerCase()
      const fromTopics = allTopics
        .filter((t) => !(current.kind === 'topic' && current.id === Number(t.topic_id)))
        .filter((t) => !q || t.title.toLowerCase().includes(q) || String(t.topic_number) === q || `tema ${t.topic_number}`.includes(q))
        .map((t): MentionItem => ({ id: String(t.topic_id), label: `T${t.topic_number} · ${t.title}`, hint: t.category, hasNote: withNotes.has(Number(t.topic_id)), kind: 'topic' }))
      const fromAnnexes = allAnnexes
        .filter((a) => !(current.kind === 'annex' && current.id === a.id))
        .filter((a) => !q || a.title.toLowerCase().includes(q) || 'anexo'.startsWith(q))
        .map((a): MentionItem => {
          const parent = a.topic_id ? allTopics.find((t) => Number(t.topic_id) === a.topic_id) : null
          return { id: `a${a.id}`, label: `Anexo · ${a.title}`, hint: parent ? `Anexo del tema ${parent.topic_number}` : 'Anexo suelto', hasNote: true, kind: 'annex' }
        })
      return [...fromTopics, ...fromAnnexes].slice(0, 8)
    },
  }), [])

  const instance = useEditor({
    extensions,
    content: (loaded.content ?? undefined) as NoteDoc | undefined,
    editorProps: {
      attributes: { spellcheck: 'true', lang: 'es', 'aria-label': 'Texto del documento' },
      handleKeyDown: (_view, event) => {
        const mod = event.metaKey || event.ctrlKey
        const ed = editorRef.current
        if (!mod || !ed) return false
        const key = event.key.toLowerCase()
        if (key === 'k' && event.shiftKey) {
          const { from, to } = ed.state.selection
          if (from === to) return false
          event.preventDefault()
          setPicker({ from, to, text: ed.state.doc.textBetween(from, to, ' ').trim() })
          return true
        }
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
          const raw = mention.getAttribute('data-id') ?? ''
          onOpenDocRef.current(raw.startsWith('a') ? { kind: 'annex', id: Number(raw.slice(1)) } : { kind: 'topic', id: Number(raw) })
          return true
        }
        const link = el.closest('a[href]')
        if (link && (event.metaKey || event.ctrlKey)) {
          window.open(link.getAttribute('href') ?? '', '_blank', 'noopener,noreferrer')
          return true
        }
        return false
      },
      handleDOMEvents: {
        mouseover: (_view, event) => {
          // En pantallas táctiles no hay "pasar por encima": allí se abre con el toque
          if (window.matchMedia('(hover: none)').matches) return false
          const ref = (event.target as HTMLElement).closest?.<HTMLElement>('[data-note-link]')
          if (ref) openPreview(ref, false)
          return false
        },
        click: (_view, event) => {
          const ref = (event.target as HTMLElement).closest?.<HTMLElement>('[data-note-link]')
          if (ref) openPreview(ref, true)
          return false
        },
        mouseout: (_view, event) => {
          if ((event.target as HTMLElement).closest?.('[data-note-link]')) closePreviewSoon()
          return false
        },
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

  const saveDoc = useCallback<SaveFn>(
    (payload, options) => (doc.kind === 'topic' ? saveNote(doc.id, payload, options) : saveAnnexContent(doc.id, payload, options)),
    [doc.kind, doc.id],
  )

  const autosave = useAutosave({
    editor: instance,
    saveDoc,
    initialRevision: loaded.revision,
    initialUpdatedAt: loaded.updated_at,
    onSaved,
  })
  useEffect(() => { autosaveRef.current = autosave })

  // Al llegar desde un enlace entre apuntes: ir al fragmento enlazado y seleccionarlo
  useEffect(() => {
    if (!instance || !jump || jump.kind !== doc.kind || jump.id !== doc.id) return
    const timer = window.setTimeout(() => {
      const range = findQuote(instance.state.doc, jump)
      if (range) instance.chain().focus().setTextSelection(range).scrollIntoView().run()
      else if (jump.quote) showNotice('Ese texto ya no está en el documento (se habrá editado).')
      onJumpDone()
    }, 0)
    return () => window.clearTimeout(timer)
  }, [instance, jump, doc.kind, doc.id, onJumpDone, showNotice])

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
      learned: e ? learnedBlocks(e.state.doc, loaded.progress).length : 0,
    }),
  })

  function removeLearned() {
    if (!editor) return
    const removed = removeLearnedBlocks(editor, loaded.progress)
    showNotice(`${removed === 1 ? '1 fallo superado quitado' : `${removed} fallos superados quitados`} de los apuntes. ${MOD}+Z para recuperarlos.`)
  }

  function togglePref(key: string, value: boolean, set: (v: boolean) => void) {
    set(value)
    try { localStorage.setItem(key, value ? '1' : '0') } catch { /* sin almacenamiento */ }
  }

  function markdownText(): string {
    return `# ${exportTitle}\n\n${editorRef.current?.getMarkdown() ?? ''}\n`
  }

  function downloadMarkdown() {
    const blob = new Blob([markdownText()], { type: 'text/markdown;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `${topic ? `tema-${topic.topic_number}` : 'anexo'}-${slugify(docTitle)}.md`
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
          <button type="button" onClick={onOpenDrawer} className="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high lg:hidden">
            <span className="material-symbols-outlined text-[20px]">menu_open</span>
            Temas
          </button>
          <button
            type="button"
            onClick={onToggleSidebar}
            title={`${sidebarOpen ? 'Ocultar' : 'Mostrar'} la lista de temas (${MOD}+\\)`}
            aria-label={sidebarOpen ? 'Ocultar la lista de temas' : 'Mostrar la lista de temas'}
            className="hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container-high hover:text-on-surface lg:flex"
          >
            <span className="material-symbols-outlined text-[20px]">{sidebarOpen ? 'left_panel_close' : 'left_panel_open'}</span>
          </button>
          <span className="hidden min-w-0 truncate text-sm text-on-surface-variant lg:block">
            Apuntes <span className="mx-1 opacity-50">/</span>
            {topic ? (
              <>{topic.category ?? 'Sin bloque'} <span className="mx-1 opacity-50">/</span> <span className="font-semibold text-on-surface">Tema {topic.topic_number}</span></>
            ) : (
              <>{annexParent ? `Tema ${annexParent.topic_number}` : 'Anexos'} <span className="mx-1 opacity-50">/</span> <span className="font-semibold text-on-surface">{docTitle}</span></>
            )}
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
                <div className="absolute right-0 top-full z-30 mt-1 w-60 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl">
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
            <button type="button" onClick={autosave.loadServerVersion} className="rounded-lg bg-surface-container-lowest px-3 py-1.5 font-semibold text-on-surface shadow-sm hover:bg-surface-container-lowest">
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
          {annex ? (
            <AnnexHeader
              annexId={annex.id}
              title={annex.title}
              topicId={annex.topic_id}
              topics={topics}
              words={words}
              edited={autosave.savedAt ? relativeTime(autosave.savedAt) : ''}
              onDeleted={onAnnexDeleted}
            />
          ) : (
            <header className="note-doc-header pb-4 pt-8 md:pt-12">
              <p className="text-xs font-bold uppercase tracking-wider text-primary">
                Tema {topic?.topic_number}{topic?.category ? ` · ${topic.category}` : ''}
              </p>
              <h1 className="mt-1 font-headline text-3xl font-extrabold leading-tight tracking-tight text-on-surface md:text-4xl">{docTitle}</h1>
              <p className="mt-2 text-xs text-on-surface-variant">
                {words} {words === 1 ? 'palabra' : 'palabras'}
                {words > 0 && <> · {readingMinutes(words)} min de lectura</>}
                {autosave.savedAt && <> · editado {relativeTime(autosave.savedAt)}</>}
              </p>
            </header>
          )}

          {stats.learned > 0 && (
            <div className="no-print mb-4 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-outline-variant/60 bg-surface-container-low px-4 py-3 text-sm text-on-surface">
              <span className="material-symbols-outlined text-[20px] text-primary">task_alt</span>
              <span className="min-w-0 flex-1">
                {stats.learned === 1 ? 'Hay 1 aviso de un fallo que ya has superado.' : `Hay ${stats.learned} avisos de fallos que ya has superado.`}
              </span>
              <button type="button" onClick={removeLearned} className="rounded-lg bg-primary px-3 py-1.5 font-semibold text-on-primary hover:opacity-90">
                Quitar de los apuntes
              </button>
            </div>
          )}

          <FailureProgressContext.Provider value={loaded.progress}>
            {instance && <EditorContent editor={instance} />}
          </FailureProgressContext.Provider>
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
          {!linkTarget && !picker && (
            <BubbleToolbar
              editor={editor}
              onLink={() => { const t = currentLinkTarget(editor); if (t) setLinkTarget(t) }}
              onNoteLink={() => {
                const { from, to } = editor.state.selection
                if (from !== to) setPicker({ from, to, text: editor.state.doc.textBetween(from, to, ' ').trim() })
              }}
            />
          )}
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
      {editor && picker && (
        <NoteLinkPicker
          topics={topics}
          annexes={annexes}
          notes={notes}
          current={doc}
          sourceText={picker.text}
          onClose={() => { setPicker(null); editor.commands.focus() }}
          onPick={(attrs) => {
            editor.chain().focus().setTextSelection({ from: picker.from, to: picker.to }).setNoteLink(attrs).run()
            setPicker(null)
            showNotice('Enlace creado: pasa el ratón por encima para ver el texto al que lleva')
          }}
        />
      )}
      {editor && preview && (
        <NoteLinkPreview
          attrs={preview.attrs}
          anchor={preview.el}
          topics={topics}
          annexes={annexes}
          canEdit
          onEnter={keepPreview}
          onLeave={closePreviewSoon}
          onClose={() => setPreview(null)}
          onOpen={() => {
            const attrs = preview.attrs
            setPreview(null)
            onOpenDoc({ kind: attrs.kind, id: attrs.id }, attrs)
          }}
          onRemove={() => {
            // Se coloca el cursor dentro del enlace para quitar la marca entera
            const pos = editor.view.posAtDOM(preview.el, 0)
            editor.chain().focus().setTextSelection(pos + 1).extendMarkRange('noteLink').unsetNoteLink().run()
            setPreview(null)
          }}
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
