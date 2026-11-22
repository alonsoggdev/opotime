import { useCallback, useEffect, useRef, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { ApiError } from '../../services/api'
import type { NoteDoc, NoteMeta, TopicNote } from '../../types'

export type SaveStatus = 'saved' | 'dirty' | 'saving' | 'error' | 'conflict'

const DEBOUNCE_MS = 1200
const RETRY_MS = 6000
// Los guardados al cerrar la pestaña (keepalive) tienen un límite de 64 KB en los navegadores
const KEEPALIVE_LIMIT = 60_000

export type SaveFn = (
  payload: { content: NoteDoc; revision: number; force?: boolean },
  options: { keepalive?: boolean },
) => Promise<{ note: NoteMeta }>

interface Options {
  editor: Editor | null
  // Guarda el documento (el de un tema o el de un anexo); con un conflicto lanza ApiError 409 con { note }
  saveDoc: SaveFn
  initialRevision: number
  initialUpdatedAt: string | null
  onSaved?: (meta: NoteMeta) => void
}

// Guarda los apuntes solos: espera a que se deje de escribir, reintenta si falla y detecta
// cuando la nota se ha cambiado desde otra ventana (revisión distinta → conflicto).
export function useAutosave({ editor, saveDoc, initialRevision, initialUpdatedAt, onSaved }: Options) {
  const [status, setStatus] = useState<SaveStatus>('saved')
  const [savedAt, setSavedAt] = useState<string | null>(initialUpdatedAt)
  const [conflict, setConflict] = useState<TopicNote | null>(null)

  const revision = useRef(initialRevision)
  const dirty = useRef(false)
  const inflight = useRef<Promise<void> | null>(null)
  const timer = useRef<number | undefined>(undefined)
  const blocked = useRef(false) // hay un conflicto sin resolver: no se guarda nada
  const onSavedRef = useRef(onSaved)
  const saveRef = useRef<(opts?: { force?: boolean; keepalive?: boolean }) => Promise<void>>(async () => {})

  useEffect(() => { onSavedRef.current = onSaved }, [onSaved])

  // Programa un guardado dentro de `ms` (siempre sobre la versión más reciente de `save`)
  const schedule = useCallback((ms: number) => {
    window.clearTimeout(timer.current)
    timer.current = window.setTimeout(() => { void saveRef.current() }, ms)
  }, [])

  const save = useCallback(async (opts: { force?: boolean; keepalive?: boolean } = {}): Promise<void> => {
    window.clearTimeout(timer.current)
    if (!editor || editor.isDestroyed) return
    if (inflight.current) await inflight.current
    if (blocked.current && !opts.force) return
    if (!dirty.current && !opts.force) return

    dirty.current = false
    setStatus('saving')

    const content = editor.getJSON() as NoteDoc
    const payload = { content, revision: revision.current, force: opts.force }
    const keepalive = opts.keepalive && JSON.stringify(payload).length < KEEPALIVE_LIMIT

    const request = saveDoc(payload, { keepalive })
      .then(({ note }) => {
        revision.current = note.revision
        blocked.current = false
        setConflict(null)
        setSavedAt(note.updated_at)
        onSavedRef.current?.(note)
        if (dirty.current) {
          setStatus('dirty')
          schedule(DEBOUNCE_MS)
        } else {
          setStatus('saved')
        }
      })
      .catch((error: unknown) => {
        dirty.current = true
        if (error instanceof ApiError && error.status === 409) {
          const note = (error.payload as { note?: TopicNote } | null)?.note ?? null
          blocked.current = true
          setConflict(note)
          setStatus('conflict')
          return
        }
        setStatus('error')
        schedule(RETRY_MS)
      })
      .finally(() => { inflight.current = null })

    inflight.current = request
    await request
  }, [editor, saveDoc, schedule])

  useEffect(() => { saveRef.current = save }, [save])

  // Se llama en cada cambio del documento
  const markDirty = useCallback(() => {
    dirty.current = true
    if (blocked.current) return
    setStatus((s) => (s === 'saving' ? s : 'dirty'))
    schedule(DEBOUNCE_MS)
  }, [schedule])

  // Resolución de conflicto: quedarse con la versión del servidor…
  const loadServerVersion = useCallback(() => {
    if (!editor || !conflict) return
    editor.commands.setContent((conflict.content ?? { type: 'doc', content: [{ type: 'paragraph' }] }) as never, { emitUpdate: false })
    revision.current = conflict.revision
    dirty.current = false
    blocked.current = false
    setConflict(null)
    setSavedAt(conflict.updated_at)
    setStatus('saved')
  }, [editor, conflict])

  // …o sobrescribirla con la propia
  const keepMine = useCallback(() => {
    dirty.current = true
    void save({ force: true })
  }, [save])

  // Al guardar antes de salir: al cambiar de pestaña/ventana, al cerrar y al desmontar
  useEffect(() => {
    const onHide = () => { if (document.visibilityState === 'hidden' && dirty.current) void save({ keepalive: true }) }
    const onBeforeUnload = (e: BeforeUnloadEvent) => {
      if (dirty.current || inflight.current) {
        void save({ keepalive: true })
        e.preventDefault()
        e.returnValue = ''
      }
    }
    document.addEventListener('visibilitychange', onHide)
    window.addEventListener('beforeunload', onBeforeUnload)
    return () => {
      document.removeEventListener('visibilitychange', onHide)
      window.removeEventListener('beforeunload', onBeforeUnload)
    }
  }, [save])

  useEffect(() => () => {
    window.clearTimeout(timer.current)
    if (dirty.current && !blocked.current) void save()
  }, [save])

  return { status, savedAt, conflict, markDirty, saveNow: save, loadServerVersion, keepMine }
}
