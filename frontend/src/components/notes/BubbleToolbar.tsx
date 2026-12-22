import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import type { Editor } from '@tiptap/core'
import { useEditorState } from '@tiptap/react'
import { BubbleMenu } from '@tiptap/react/menus'
import { CellSelection } from '@tiptap/pm/tables'
import { NodeSelection } from '@tiptap/pm/state'
import { ColorPalette } from './ColorPalette'
import { TURN_INTO } from './turnInto'
import { MOD } from './noteUtils'

export function TurnIntoList({ editor, onDone }: { editor: Editor; onDone?: () => void }) {
  return (
    <div className="w-52 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl" onMouseDown={(e) => e.preventDefault()}>
      <p className="px-2 pb-1 pt-1 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant/70">Convertir en</p>
      {TURN_INTO.map((o) => (
        <button
          key={o.id}
          type="button"
          onClick={() => { o.apply(editor); onDone?.() }}
          className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high"
        >
          <span className="material-symbols-outlined text-[18px] text-on-surface-variant">{o.icon}</span>
          <span className="flex-1">{o.label}</span>
          {o.isActive(editor) && <span className="material-symbols-outlined text-[16px] text-primary">check</span>}
        </button>
      ))}
    </div>
  )
}

function Btn({ label, shortcut, active, onClick, children }: { label: string; shortcut?: string; active?: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      title={shortcut ? `${label} (${shortcut})` : label}
      onClick={onClick}
      className={`flex h-8 min-w-8 items-center justify-center rounded-lg px-1.5 text-sm transition-colors ${active ? 'bg-primary-fixed text-primary' : 'text-on-surface hover:bg-surface-container-high'}`}
    >
      {children}
    </button>
  )
}

const Sep = () => <span className="mx-0.5 h-5 w-px bg-outline-variant/60" />

type Menu = 'turn' | 'color' | 'more' | null

// Barra flotante al seleccionar texto: formato rápido, enlace, color y conversión del bloque
export function BubbleToolbar({ editor, onLink, onNoteLink }: { editor: Editor; onLink: () => void; onNoteLink: () => void }) {
  const [menu, setMenu] = useState<Menu>(null)
  const rootRef = useRef<HTMLDivElement>(null)

  const state = useEditorState({
    editor,
    selector: ({ editor: e }) => ({
      bold: e.isActive('bold'),
      italic: e.isActive('italic'),
      underline: e.isActive('underline'),
      strike: e.isActive('strike'),
      code: e.isActive('code'),
      link: e.isActive('link'),
      noteLink: e.isActive('noteLink'),
      sub: e.isActive('subscript'),
      sup: e.isActive('superscript'),
      color: (e.getAttributes('textStyle').color as string | undefined) ?? null,
      highlight: (e.getAttributes('highlight').color as string | undefined) ?? null,
      turn: TURN_INTO.find((o) => o.isActive(e))?.label ?? 'Texto',
    }),
  })

  useEffect(() => {
    if (!menu) return
    function onDown(e: MouseEvent) {
      if (!rootRef.current?.contains(e.target as Element)) setMenu(null)
    }
    document.addEventListener('mousedown', onDown)
    return () => document.removeEventListener('mousedown', onDown)
  }, [menu])

  const toggle = (m: Menu) => setMenu((cur) => (cur === m ? null : m))
  const c = () => editor.chain().focus()

  return (
    <BubbleMenu
      editor={editor}
      pluginKey="textBubble"
      updateDelay={60}
      options={{ placement: 'top', offset: 10, flip: true, shift: { padding: 8 } }}
      shouldShow={({ editor: e, state: s }) =>
        e.isEditable
        && !s.selection.empty
        && !(s.selection instanceof CellSelection)
        && !(s.selection instanceof NodeSelection)
        && !e.isActive('codeBlock')}
    >
      <div ref={rootRef} className="relative" onMouseDown={(e) => e.preventDefault()}>
        <div className="flex items-center gap-0.5 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1 shadow-xl">
          <button
            type="button"
            onClick={() => toggle('turn')}
            className="flex h-8 items-center gap-1 rounded-lg px-2 text-sm font-semibold text-on-surface hover:bg-surface-container-high"
          >
            {state.turn}
            <span className="material-symbols-outlined text-[16px]">expand_more</span>
          </button>
          <Sep />
          <Btn label="Negrita" shortcut={`${MOD}+B`} active={state.bold} onClick={() => c().toggleBold().run()}><span className="font-bold">B</span></Btn>
          <Btn label="Cursiva" shortcut={`${MOD}+I`} active={state.italic} onClick={() => c().toggleItalic().run()}><span className="italic font-serif">I</span></Btn>
          <Btn label="Subrayado" shortcut={`${MOD}+U`} active={state.underline} onClick={() => c().toggleUnderline().run()}><span className="underline">U</span></Btn>
          <Btn label="Tachado" shortcut={`${MOD}+Shift+S`} active={state.strike} onClick={() => c().toggleStrike().run()}><span className="line-through">S</span></Btn>
          <Btn label="Código" shortcut={`${MOD}+E`} active={state.code} onClick={() => c().toggleCode().run()}><span className="material-symbols-outlined text-[18px]">code</span></Btn>
          <Sep />
          <Btn label="Enlace web" shortcut={`${MOD}+K`} active={state.link} onClick={onLink}><span className="material-symbols-outlined text-[18px]">link</span></Btn>
          <Btn label="Enlazar a otro apunte" shortcut={`${MOD}+Shift+K`} active={state.noteLink} onClick={onNoteLink}><span className="material-symbols-outlined text-[18px]">add_link</span></Btn>
          <button
            type="button"
            title="Color y resaltado"
            onClick={() => toggle('color')}
            className="flex h-8 items-center gap-0.5 rounded-lg px-1.5 hover:bg-surface-container-high"
          >
            <span
              className="note-color-swatch note-hl-swatch flex h-5 w-5 items-center justify-center rounded text-[13px] font-bold ring-1 ring-inset ring-on-surface/15"
              data-color={state.color ?? undefined}
              data-hl={state.highlight ?? undefined}
              style={{ color: state.color ?? 'var(--color-on-surface)', background: state.highlight ?? 'transparent' }}
            >
              A
            </span>
            <span className="material-symbols-outlined text-[16px]">expand_more</span>
          </button>
          <Btn label="Más opciones" onClick={() => toggle('more')}><span className="material-symbols-outlined text-[18px]">more_horiz</span></Btn>
        </div>

        {menu && (
          <div className="absolute left-0 top-full z-40 mt-1.5">
            {menu === 'turn' && <TurnIntoList editor={editor} onDone={() => setMenu(null)} />}
            {menu === 'color' && (
              <ColorPalette
                activeText={state.color}
                activeHighlight={state.highlight}
                onText={(v) => { if (v) c().setColor(v).run(); else c().unsetColor().run(); setMenu(null) }}
                onHighlight={(v) => { if (v) c().setHighlight({ color: v }).run(); else c().unsetHighlight().run(); setMenu(null) }}
              />
            )}
            {menu === 'more' && (
              <div className="w-52 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1.5 shadow-xl">
                {[
                  { label: 'Subíndice', icon: 'subscript', active: state.sub, run: () => c().toggleSubscript().run() },
                  { label: 'Superíndice', icon: 'superscript', active: state.sup, run: () => c().toggleSuperscript().run() },
                  { label: 'Alinear a la izquierda', icon: 'format_align_left', active: false, run: () => c().setTextAlign('left').run() },
                  { label: 'Centrar', icon: 'format_align_center', active: false, run: () => c().setTextAlign('center').run() },
                  { label: 'Alinear a la derecha', icon: 'format_align_right', active: false, run: () => c().setTextAlign('right').run() },
                  { label: 'Quitar formato', icon: 'format_clear', active: false, run: () => c().unsetAllMarks().run() },
                ].map((item) => (
                  <button
                    key={item.label}
                    type="button"
                    onClick={() => { item.run(); setMenu(null) }}
                    className="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface hover:bg-surface-container-high"
                  >
                    <span className="material-symbols-outlined text-[18px] text-on-surface-variant">{item.icon}</span>
                    <span className="flex-1">{item.label}</span>
                    {item.active && <span className="material-symbols-outlined text-[16px] text-primary">check</span>}
                  </button>
                ))}
              </div>
            )}
          </div>
        )}
      </div>
    </BubbleMenu>
  )
}
