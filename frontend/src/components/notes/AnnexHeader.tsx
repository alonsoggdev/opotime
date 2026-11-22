import { useRef, useState } from 'react'
import type { UserTopic } from '../../types'
import { useDeleteAnnex, useUpdateAnnex } from '../../hooks/useAnnexes'

// Cabecera de un anexo: título editable, tema del que cuelga y borrado
export function AnnexHeader({ annexId, title, topicId, topics, words, edited, onDeleted }: {
  annexId: number
  title: string
  topicId: number | null
  topics: UserTopic[]
  words: number
  edited: string
  onDeleted: () => void
}) {
  const [value, setValue] = useState(title)
  const [confirming, setConfirming] = useState(false)
  const update = useUpdateAnnex()
  const remove = useDeleteAnnex()
  const input = useRef<HTMLInputElement>(null)

  // Si el título cambia desde fuera (p. ej. otro dispositivo) el campo lo sigue
  const [seenTitle, setSeenTitle] = useState(title)
  if (seenTitle !== title) {
    setSeenTitle(title)
    setValue(title)
  }

  function commitTitle() {
    const next = value.trim()
    if (!next) { setValue(title); return }
    if (next !== title) update.mutate({ id: annexId, payload: { title: next } })
  }

  return (
    <header className="note-doc-header pb-4 pt-8 md:pt-12">
      <p className="flex flex-wrap items-center gap-x-2 text-xs font-bold uppercase tracking-wider text-primary">
        <span className="material-symbols-outlined text-[16px]">menu_book</span>
        Anexo
      </p>
      <input
        ref={input}
        value={value}
        maxLength={200}
        onChange={(e) => setValue(e.target.value)}
        onBlur={commitTitle}
        onKeyDown={(e) => {
          if (e.key === 'Enter') { e.preventDefault(); input.current?.blur() }
          if (e.key === 'Escape') { setValue(title); input.current?.blur() }
        }}
        aria-label="Título del anexo"
        className="annex-title-input mt-1 w-full rounded-lg border border-transparent bg-transparent px-0 text-on-surface outline-none hover:border-outline-variant/50 focus:border-primary"
      />
      <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-on-surface-variant">
        <span>{words} {words === 1 ? 'palabra' : 'palabras'}{edited && <> · editado {edited}</>}</span>
        <label className="no-print flex items-center gap-1.5">
          <span className="material-symbols-outlined text-[16px]">link</span>
          Cuelga del
          <select
            value={topicId ?? ''}
            onChange={(e) => update.mutate({ id: annexId, payload: { topic_id: e.target.value ? Number(e.target.value) : null } })}
            className="max-w-[16rem] rounded-lg border border-outline-variant/60 bg-surface-container-lowest px-2 py-1 text-xs text-on-surface outline-none focus:border-primary"
          >
            <option value="">(ningún tema: anexo suelto)</option>
            {topics.map((t) => <option key={t.topic_id} value={Number(t.topic_id)}>Tema {t.topic_number}: {t.title}</option>)}
          </select>
        </label>
        <span className="no-print ml-auto">
          {confirming ? (
            <span className="flex items-center gap-2">
              <span className="font-semibold text-error">¿Eliminar este anexo y todo su texto?</span>
              <button
                type="button"
                disabled={remove.isPending}
                onClick={() => remove.mutate(annexId, { onSuccess: onDeleted })}
                className="rounded-lg bg-error px-2.5 py-1 font-semibold text-on-error disabled:opacity-50"
              >
                Sí, eliminar
              </button>
              <button type="button" onClick={() => setConfirming(false)} className="rounded-lg bg-surface-container-high px-2.5 py-1 font-semibold">Cancelar</button>
            </span>
          ) : (
            <button type="button" onClick={() => setConfirming(true)} className="flex items-center gap-1 rounded-lg px-2 py-1 font-semibold text-on-surface-variant hover:bg-error-container/50 hover:text-error">
              <span className="material-symbols-outlined text-[16px]">delete</span>
              Eliminar anexo
            </button>
          )}
        </span>
      </div>
    </header>
  )
}
