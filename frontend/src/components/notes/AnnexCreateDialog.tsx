import { useEffect, useRef, useState } from 'react'
import type { UserTopic } from '../../types'
import { useCreateAnnex } from '../../hooks/useAnnexes'

// Diálogo para crear un anexo (una fuente de información que amplía un tema)
export function AnnexCreateDialog({ topics, defaultTopicId, onCreated, onClose }: {
  topics: UserTopic[]
  defaultTopicId: number | null
  onCreated: (annexId: number) => void
  onClose: () => void
}) {
  const [title, setTitle] = useState('')
  const [topicId, setTopicId] = useState<number | null>(defaultTopicId)
  const [error, setError] = useState<string | null>(null)
  const create = useCreateAnnex()
  const input = useRef<HTMLInputElement>(null)

  useEffect(() => { input.current?.focus() }, [])

  function submit(e: React.FormEvent) {
    e.preventDefault()
    const name = title.trim()
    if (!name) { setError('Ponle un nombre al anexo.'); return }
    create.mutate(
      { title: name, topic_id: topicId },
      {
        onSuccess: ({ annex }) => onCreated(annex.id),
        onError: () => setError('No se pudo crear el anexo. Inténtalo de nuevo.'),
      },
    )
  }

  return (
    <div className="fixed inset-0 z-[72] flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose}>
      <form onSubmit={submit} className="w-full max-w-md rounded-2xl bg-surface-container-lowest p-5 shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <div className="flex items-center gap-2">
          <span className="material-symbols-outlined text-primary">menu_book</span>
          <h2 className="font-headline text-lg font-extrabold text-on-surface">Nuevo anexo</h2>
        </div>
        <p className="mt-1 text-sm text-on-surface-variant">
          Un anexo es una fuente que amplía tus temas: la Constitución, una ley, un cuadro resumen… Puedes enlazar a cualquier parte de él desde tus apuntes.
        </p>

        <label className="mt-4 block text-xs font-bold uppercase tracking-wide text-on-surface-variant">Nombre</label>
        <input
          ref={input}
          value={title}
          maxLength={200}
          onChange={(e) => { setTitle(e.target.value); setError(null) }}
          onKeyDown={(e) => { if (e.key === 'Escape') onClose() }}
          placeholder="Constitución Española"
          className="mt-1 w-full rounded-lg border border-outline-variant bg-surface px-3 py-2 text-sm outline-none focus:border-primary"
        />

        <label className="mt-3 block text-xs font-bold uppercase tracking-wide text-on-surface-variant">Cuelga del tema</label>
        <select
          value={topicId ?? ''}
          onChange={(e) => setTopicId(e.target.value ? Number(e.target.value) : null)}
          className="mt-1 w-full rounded-lg border border-outline-variant bg-surface px-3 py-2 text-sm outline-none focus:border-primary"
        >
          <option value="">Ninguno (anexo suelto)</option>
          {topics.map((t) => <option key={t.topic_id} value={Number(t.topic_id)}>Tema {t.topic_number}: {t.title}</option>)}
        </select>

        {error && <p className="mt-2 text-sm text-error">{error}</p>}

        <div className="mt-5 flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded-lg px-3 py-2 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high">Cancelar</button>
          <button type="submit" disabled={create.isPending} className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:opacity-90 disabled:opacity-50">
            {create.isPending ? 'Creando…' : 'Crear anexo'}
          </button>
        </div>
      </form>
    </div>
  )
}
