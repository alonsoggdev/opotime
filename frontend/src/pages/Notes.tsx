import { useCallback, useEffect, useMemo, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useTopics } from '../hooks/useTopics'
import { NOTES_KEY, useNotesSummary } from '../hooks/useNotes'
import { navigate } from '../router'
import { NoteEditor } from '../components/notes/NoteEditor'
import { NotesSidebar } from '../components/notes/NotesSidebar'
import { QuickSwitcher } from '../components/notes/QuickSwitcher'

const LAST_TOPIC_KEY = 'notes_last_topic'

function topicFromUrl(): number | null {
  const value = new URLSearchParams(window.location.search).get('topic')
  const id = value ? Number(value) : NaN
  return Number.isInteger(id) && id > 0 ? id : null
}

function lastTopic(): number | null {
  try {
    const id = Number(localStorage.getItem(LAST_TOPIC_KEY))
    return Number.isInteger(id) && id > 0 ? id : null
  } catch {
    return null
  }
}

export function Notes() {
  const queryClient = useQueryClient()
  const { data: topicsData, isLoading } = useTopics()
  const { data: summary = [] } = useNotesSummary()
  const [urlTopic, setUrlTopic] = useState<number | null>(topicFromUrl)
  const [drawer, setDrawer] = useState(false)
  const [switcher, setSwitcher] = useState(false)

  const topics = useMemo(() => topicsData?.topics ?? [], [topicsData])
  const noteTopicIds = useMemo(() => new Set(summary.map((n) => n.topic_id)), [summary])

  // Tema abierto: el de la URL; si no, el último que se vio; si no, el de la nota más reciente o el primero
  const selectedId = useMemo(() => {
    const exists = (id: number | null) => id !== null && topics.some((t) => Number(t.topic_id) === id)
    if (exists(urlTopic)) return urlTopic
    const last = lastTopic()
    if (exists(last)) return last
    return summary.find((n) => exists(n.topic_id))?.topic_id ?? (topics[0] ? Number(topics[0].topic_id) : null)
  }, [urlTopic, topics, summary])

  const selected = topics.find((t) => Number(t.topic_id) === selectedId) ?? null

  // Atrás / adelante del navegador
  useEffect(() => {
    const onPop = () => setUrlTopic(topicFromUrl())
    window.addEventListener('popstate', onPop)
    return () => window.removeEventListener('popstate', onPop)
  }, [])

  const selectTopic = useCallback((id: number) => {
    setUrlTopic(id)
    setDrawer(false)
    setSwitcher(false)
    try { localStorage.setItem(LAST_TOPIC_KEY, String(id)) } catch { /* sin almacenamiento */ }
    navigate(`/notes?topic=${id}`)
  }, [])

  // Ctrl/⌘ + K abre el buscador (el editor se lo queda cuando hay texto seleccionado para crear un enlace)
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k' && !e.defaultPrevented) {
        e.preventDefault()
        setSwitcher(true)
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const refreshSummary = useCallback(() => {
    void queryClient.invalidateQueries({ queryKey: [...NOTES_KEY, 'summary'] })
  }, [queryClient])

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

  const sidebar = (
    <NotesSidebar topics={topics} summary={summary} selectedId={selectedId} onSelect={selectTopic} onOpenSwitcher={() => setSwitcher(true)} />
  )

  return (
    <div className="flex">
      {/* Lista de temas (escritorio) */}
      <aside className="no-print sticky top-0 hidden h-screen w-72 shrink-0 border-r border-outline-variant/40 bg-surface-container-lowest/60 lg:block">
        {sidebar}
      </aside>

      {/* Lista de temas (móvil/tablet): cajón */}
      {drawer && (
        <div className="no-print fixed inset-0 z-50 lg:hidden" onClick={() => setDrawer(false)}>
          <div className="absolute inset-0 bg-black/40" />
          <div className="absolute inset-y-0 left-0 w-[85%] max-w-sm bg-surface shadow-2xl" onClick={(e) => e.stopPropagation()}>
            {sidebar}
          </div>
        </div>
      )}

      <section className="min-w-0 flex-1">
        {selected && (
          <NoteEditor
            key={selected.topic_id}
            topic={selected}
            topics={topics}
            noteTopicIds={noteTopicIds}
            onOpenTopic={selectTopic}
            onOpenSidebar={() => setDrawer(true)}
            onSaved={refreshSummary}
          />
        )}
      </section>

      {switcher && <QuickSwitcher topics={topics} summary={summary} onSelect={selectTopic} onClose={() => setSwitcher(false)} />}
    </div>
  )
}
