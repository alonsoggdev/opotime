import { useEffect, useRef, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { BubbleMenu } from '@tiptap/react/menus'
import { normalizeUrl, safeHref } from './linkUtils'
import type { LinkTarget } from './linkUtils'

// Panel flotante con el campo de la URL (fuera de la barra de selección para no perder el foco)
export function LinkDialog({ editor, target, onClose }: { editor: Editor; target: LinkTarget; onClose: () => void }) {
  const [value, setValue] = useState(target.href)
  const [error, setError] = useState(false)
  const inputRef = useRef<HTMLInputElement>(null)
  const coords = editor.view.coordsAtPos(target.to)

  useEffect(() => { inputRef.current?.focus(); inputRef.current?.select() }, [])

  function apply() {
    const href = normalizeUrl(value)
    if (!href) { setError(true); return }
    editor.chain().focus().setTextSelection({ from: target.from, to: target.to }).setLink({ href }).run()
    onClose()
  }

  function remove() {
    editor.chain().focus().setTextSelection({ from: target.from, to: target.to }).unsetLink().run()
    onClose()
  }

  return (
    <div className="fixed inset-0 z-[70]" onMouseDown={onClose}>
      <div
        className="absolute w-80 max-w-[calc(100vw-1.5rem)] rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-3 shadow-2xl"
        style={{ left: Math.max(12, Math.min(coords.left, window.innerWidth - 332)), top: Math.min(coords.bottom + 8, window.innerHeight - 140) }}
        onMouseDown={(e) => e.stopPropagation()}
      >
        <label className="mb-1.5 block text-xs font-bold uppercase tracking-wide text-on-surface-variant">Enlace</label>
        <input
          ref={inputRef}
          value={value}
          onChange={(e) => { setValue(e.target.value); setError(false) }}
          onKeyDown={(e) => {
            if (e.key === 'Enter') { e.preventDefault(); apply() }
            if (e.key === 'Escape') { e.preventDefault(); onClose(); editor.commands.focus() }
          }}
          placeholder="Pega o escribe una URL (p. ej. boe.es)"
          className={`w-full rounded-lg border bg-surface px-3 py-2 text-sm text-on-surface outline-none focus:border-primary ${error ? 'border-error' : 'border-outline-variant'}`}
        />
        {error && <p className="mt-1 text-xs text-error">Esa dirección no parece válida.</p>}
        <div className="mt-2.5 flex items-center gap-2">
          <button type="button" onClick={apply} className="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-on-primary hover:opacity-90">
            Aplicar
          </button>
          {target.href && (
            <button type="button" onClick={remove} className="rounded-lg px-3 py-1.5 text-sm font-semibold text-error hover:bg-error-container/50">
              Quitar enlace
            </button>
          )}
          <button type="button" onClick={() => { onClose(); editor.commands.focus() }} className="ml-auto rounded-lg px-3 py-1.5 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high">
            Cancelar
          </button>
        </div>
      </div>
    </div>
  )
}

// Mini barra al colocar el cursor sobre un enlace: abrir, editar o quitar
export function LinkMenu({ editor, onEdit }: { editor: Editor; onEdit: () => void }) {
  return (
    <BubbleMenu
      editor={editor}
      pluginKey="linkBubble"
      updateDelay={150}
      options={{ placement: 'bottom-start', offset: 8, flip: true, shift: { padding: 8 } }}
      shouldShow={({ editor: e, state }) => e.isEditable && state.selection.empty && e.isActive('link')}
    >
      <div className="flex max-w-sm items-center gap-1 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1 shadow-xl" onMouseDown={(e) => e.preventDefault()}>
        <a
          href={safeHref((editor.getAttributes('link').href as string | undefined) ?? '')}
          target="_blank"
          rel="noopener noreferrer nofollow"
          className="flex min-w-0 items-center gap-1.5 rounded-lg px-2 py-1 text-sm text-primary hover:bg-primary-fixed/50"
          title="Abrir enlace"
        >
          <span className="material-symbols-outlined text-[16px]">open_in_new</span>
          <span className="max-w-[16rem] truncate">{(editor.getAttributes('link').href as string | undefined) ?? ''}</span>
        </a>
        <button type="button" onClick={onEdit} className="rounded-lg px-2 py-1 text-sm font-semibold text-on-surface hover:bg-surface-container-high">Editar</button>
        <button type="button" onClick={() => editor.chain().focus().extendMarkRange('link').unsetLink().run()} className="rounded-lg px-2 py-1 text-sm font-semibold text-error hover:bg-error-container/50">Quitar</button>
      </div>
    </BubbleMenu>
  )
}

// Diálogo para insertar una imagen desde una URL
export function ImageDialog({ onSubmit, onClose }: { onSubmit: (url: string) => void; onClose: () => void }) {
  const [value, setValue] = useState('')
  const [error, setError] = useState(false)
  const inputRef = useRef<HTMLInputElement>(null)

  useEffect(() => { inputRef.current?.focus() }, [])

  function submit() {
    const url = normalizeUrl(value)
    if (!url || !/^https?:/i.test(url)) { setError(true); return }
    onSubmit(url)
  }

  return (
    <div className="fixed inset-0 z-[70] flex items-start justify-center bg-black/30 p-4 pt-[18vh]" onMouseDown={onClose}>
      <div className="w-full max-w-md rounded-2xl bg-surface-container-lowest p-5 shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <p className="font-headline text-base font-bold text-on-surface">Insertar imagen</p>
        <p className="mt-1 text-sm text-on-surface-variant">Pega la dirección de la imagen. También puedes pegar o arrastrar una captura directamente en el texto.</p>
        <input
          ref={inputRef}
          value={value}
          onChange={(e) => { setValue(e.target.value); setError(false) }}
          onKeyDown={(e) => {
            if (e.key === 'Enter') { e.preventDefault(); submit() }
            if (e.key === 'Escape') onClose()
          }}
          placeholder="https://…/imagen.png"
          className={`mt-3 w-full rounded-lg border bg-surface px-3 py-2 text-sm outline-none focus:border-primary ${error ? 'border-error' : 'border-outline-variant'}`}
        />
        {error && <p className="mt-1 text-xs text-error">Introduce una URL que empiece por http o https.</p>}
        <div className="mt-4 flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded-lg px-3 py-2 text-sm font-semibold text-on-surface-variant hover:bg-surface-container-high">Cancelar</button>
          <button type="button" onClick={submit} className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:opacity-90">Insertar</button>
        </div>
      </div>
    </div>
  )
}
