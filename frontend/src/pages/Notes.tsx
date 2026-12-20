import { useCallback, useEffect, useMemo, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useTopics } from '../hooks/useTopics'
import { useAnnexes } from '../hooks/useAnnexes'
import { NOTES_KEY, useNotesSummary } from '../hooks/useNotes'
import { navigate } from '../navigation'
import { NoteEditor } from '../components/notes/NoteEditor'
import { NotesSidebar } from '../components/notes/NotesSidebar'
import { QuickSwitcher } from '../components/notes/QuickSwitcher'
import { AnnexCreateDialog } from '../components/notes/AnnexCreateDialog'
import type { NoteLinkAttrs, NoteRef } from '../types'

const LAST_DOC_KEY = 'notes_last_doc'
const SIDEBAR_KEY = 'notes_sidebar_open'

// Documento de la URL: ?topic=ID o ?annex=ID
function docFromUrl(): NoteRef | null {
  const params = new URLSearchParams(window.location.search)
  const annex = Number(params.get('annex'))
  if (Number.isInteger(annex) && annex > 0) return { kind: 'annex', id: annex }
  const topic = Number(params.get('topic'))
  return Number.isInteger(topic) && topic > 0 ? { kind: 'topic', id: topic } : null
}

function lastDoc(): NoteRef | null {
  try {
    const [kind, id] = (localStorage.getItem(LAST_DOC_KEY) ?? '').split(':')
    const n = Number(id)
    return (kind === 'topic' || kind === 'annex') && Number.isInteger(n) && n > 0 ? { kind, id: n } : null
  } catch {
    return null
  }
}

function readSidebarPref(): boolean {
  try {
    return localStorage.getItem(SIDEBAR_KEY) !== '0'
  } catch {
    return true
  }
}

const urlFor = (ref: NoteRef) => `/notes?${ref.kind}=${ref.id}`

export function Notes() {
  const queryClient = useQueryClient()
  const { data: topicsData, isLoading } = useTopics()
  const { data: summary = [] } = useNotesSummary()
  const { data: annexes = [] } = useAnnexes()
  const [urlDoc, setUrlDoc] = useState<NoteRef | null>(docFromUrl)
  const [drawer, setDrawer] = useState(false)
  const [switcher, setSwitcher] = useState(false)
  const [sidebarOpen, setSidebarOpen] = useState(readSidebarPref)
  const [creating, setCreating] = useState<{ topicId: number | null } | null>(null)
  const [jump, setJump] = useState<NoteLinkAttrs | null>(null)

  const topics = useMemo(() => topicsData?.topics ?? [], [topicsData])

  // Documento abierto: el de la URL; si no, el último que se vio; si no, el de la nota más reciente o el primer tema
  const selected = useMemo<NoteRef | null>(() => {
    const exists = (ref: NoteRef | null) => ref !== null && (ref.kind === 'topic'
      ? topics.some((t) => Number(t.topic_id) === ref.id)
      : annexes.some((a) => a.id === ref.id))
    if (exists(urlDoc)) return urlDoc
    const last = lastDoc()
    if (exists(last)) return last
    const recent = summary.find((n) => topics.some((t) => Number(t.topic_id) === n.topic_id))
    if (recent) return { kind: 'topic', id: recent.topic_id }
    return topics[0] ? { kind: 'topic', id: Number(topics[0].topic_id) } : null
  }, [urlDoc, topics, annexes, summary])

  // Atrás / adelante del navegador
  useEffect(() => {
    const onPop = () => setUrlDoc(docFromUrl())
    window.addEventListener('popstate', onPop)
    return () => window.removeEventListener('popstate', onPop)
  }, [])

  const selectDoc = useCallback((ref: NoteRef, target?: NoteLinkAttrs) => {
    setUrlDoc(ref)
    setJump(target && target.quote ? target : null)
    setDrawer(false)
    setSwitcher(false)
    try { localStorage.setItem(LAST_DOC_KEY, `${ref.kind}:${ref.id}`) } catch { /* sin almacenamiento */ }
    navigate(urlFor(ref))
  }, [])

  const setSidebar = useCallback((open: boolean) => {
    setSidebarOpen(open)
    try { localStorage.setItem(SIDEBAR_KEY, open ? '1' : '0') } catch { /* sin almacenamiento */ }
  }, [])

  // Ctrl/⌘ + K abre el buscador (el editor se lo queda cuando hay texto seleccionado para crear un enlace)
  // y Ctrl/⌘ + \ pliega o despliega la lista de temas
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (!(e.metaKey || e.ctrlKey) || e.defaultPrevented) return
      if (e.key.toLowerCase() === 'k' && !e.shiftKey) {
        e.preventDefault()
        setSwitcher(true)
      }
      if (e.key === '\\') {
        e.preventDefault()
        setSidebar(!sidebarOpen)
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [sidebarOpen, setSidebar])

  const refreshSummary = useCallback(() => {
    void queryClient.invalidateQueries({ queryKey: [...NOTES_KEY, 'summary'] })
    void queryClient.invalidateQueries({ queryKey: ['annexes'] })
  }, [queryClient])

  const clearJump = useCallback(() => setJump(null), [])

  const onAnnexDeleted = useCallback(() => {
    try { localStorage.removeItem(LAST_DOC_KEY) } catch { /* sin almacenamiento */ }
    setUrlDoc(null)
    navigate('/notes')
  }, [])

  if (isLoading) {
    return <div className="p-10 text-center text-sm text-on-surface-variant">Cargando…</div>
  }

  if (topics.length === 0) {
    return (
      <div className="mx-auto max-w-md px-6 py-24 text-center">
        <span className="material-symbols-outlined text-5xl text-primary/60">edit_note</span>
        <h1 className="mt-3 font-headline text-xl font-extrabold text-on-surface">Tus apuntes viven dentro de cada tema</h1>
        <p className="mt-2 text-sm text-on-surface-variant">Primero añade los temas de tu oposición y luego podrás escribir apuntes para cada uno.</p>
        <button type="button" onClick={() => navigate('/topics')} className="mt-5 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-on-primary">
          Ir a Temas
        </button>
      </div>
    )
  }

  const sidebar = (collapsible: boolean) => (
    <NotesSidebar
      topics={topics}
      annexes={annexes}
      summary={summary}
      selected={selected}
      onSelect={(ref) => selectDoc(ref)}
      onOpenSwitcher={() => setSwitcher(true)}
      onCreateAnnex={(topicId) => setCreating({ topicId })}
      onCollapse={collapsible ? () => setSidebar(false) : undefined}
    />
  )

  return (
    <div className="flex min-h-screen">
      {/* Lista de temas y anexos (escritorio): se pliega con el botón o con Ctrl/⌘ + \ */}
      {sidebarOpen && (
        <aside className="no-print sticky top-0 hidden h-screen w-72 shrink-0 border-r border-outline-variant/40 bg-surface-container-lowest/60 lg:block">
          {sidebar(true)}
        </aside>
      )}

      {/* Lista de temas y anexos (móvil/tablet): cajón */}
      {drawer && (
        <div className="no-print fixed inset-0 z-50 lg:hidden" onClick={() => setDrawer(false)}>
          <div className="absolute inset-0 bg-black/40" />
          <div className="absolute inset-y-0 left-0 w-[85%] max-w-sm bg-surface shadow-2xl" onClick={(e) => e.stopPropagation()}>
            {sidebar(false)}
          </div>
        </div>
      )}

      <section className="min-w-0 flex-1">
        {selected && (
          <NoteEditor
            key={`${selected.kind}-${selected.id}`}
            doc={selected}
            topics={topics}
            annexes={annexes}
            notes={summary}
            sidebarOpen={sidebarOpen}
            onToggleSidebar={() => setSidebar(!sidebarOpen)}
            onOpenDoc={selectDoc}
            onOpenDrawer={() => setDrawer(true)}
            onSaved={refreshSummary}
            jump={jump}
            onJumpDone={clearJump}
            onAnnexDeleted={onAnnexDeleted}
          />
        )}
      </section>

      {switcher && <QuickSwitcher topics={topics} annexes={annexes} summary={summary} onSelect={(ref) => selectDoc(ref)} onClose={() => setSwitcher(false)} />}
      {creating && (
        <AnnexCreateDialog
          topics={topics}
          defaultTopicId={creating.topicId}
          onClose={() => setCreating(null)}
          onCreated={(id) => { setCreating(null); selectDoc({ kind: 'annex', id }) }}
        />
      )}
    </div>
  )
}
