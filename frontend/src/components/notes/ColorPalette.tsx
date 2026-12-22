import { HIGHLIGHT_COLORS, TEXT_COLORS } from './noteConstants'
import type { NoteColor } from './noteConstants'

function Swatch({ color, active, text, onPick }: { color: NoteColor; active: boolean; text?: boolean; onPick: () => void }) {
  return (
    <button
      type="button"
      title={color.name}
      onClick={onPick}
      className={`${text ? 'note-color-swatch' : 'note-hl-swatch'} flex h-7 w-7 items-center justify-center rounded-md border text-sm font-bold transition-transform hover:scale-110 ${active ? 'border-primary ring-2 ring-primary/30' : 'border-outline-variant/70'}`}
      data-color={text ? color.value ?? undefined : undefined}
      data-hl={text ? undefined : color.value ?? undefined}
      // Sin color: el del texto / fondo normal del tema
      style={text
        ? { color: color.value ?? 'var(--color-on-surface)', background: 'var(--color-surface-container-lowest)' }
        : { background: color.value ?? 'var(--color-surface-container-lowest)' }}
    >
      {text ? 'A' : color.value === null ? <span className="material-symbols-outlined text-[16px] text-on-surface-variant">block</span> : null}
    </button>
  )
}

// Selector de color de texto y de resaltado (el mismo en la barra de selección y en el menú de bloque)
export function ColorPalette({ activeText, activeHighlight, onText, onHighlight }: {
  activeText: string | null
  activeHighlight: string | null
  onText: (value: string | null) => void
  onHighlight: (value: string | null) => void
}) {
  return (
    <div className="w-[232px] rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-3 shadow-xl" onMouseDown={(e) => e.preventDefault()}>
      <p className="mb-1.5 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant">Color del texto</p>
      <div className="mb-3 grid grid-cols-5 gap-1.5">
        {TEXT_COLORS.map((c) => (
          <Swatch key={c.name} color={c} text active={(activeText ?? null) === c.value} onPick={() => onText(c.value)} />
        ))}
      </div>
      <p className="mb-1.5 text-[11px] font-bold uppercase tracking-wide text-on-surface-variant">Resaltado</p>
      <div className="grid grid-cols-5 gap-1.5">
        {HIGHLIGHT_COLORS.map((c) => (
          <Swatch key={c.name} color={c} active={(activeHighlight ?? null) === c.value} onPick={() => onHighlight(c.value)} />
        ))}
      </div>
    </div>
  )
}
