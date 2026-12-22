import type { Editor } from '@tiptap/core'
import { BubbleMenu } from '@tiptap/react/menus'
import { CellSelection } from '@tiptap/pm/tables'

function tableElement(editor: Editor): HTMLElement | null {
  const { from } = editor.state.selection
  const dom = editor.view.domAtPos(from).node
  const el = dom instanceof Element ? dom : dom.parentElement
  return el?.closest('table') ?? null
}

// Barra sobre la tabla cuando el cursor está dentro de ella
export function TableMenu({ editor }: { editor: Editor }) {
  const c = () => editor.chain().focus()

  const actions: { label: string; title: string; run: () => void; danger?: boolean }[] = [
    { label: '+ Fila ↑', title: 'Insertar fila encima', run: () => c().addRowBefore().run() },
    { label: '+ Fila ↓', title: 'Insertar fila debajo', run: () => c().addRowAfter().run() },
    { label: '+ Col ←', title: 'Insertar columna a la izquierda', run: () => c().addColumnBefore().run() },
    { label: '+ Col →', title: 'Insertar columna a la derecha', run: () => c().addColumnAfter().run() },
    { label: '− Fila', title: 'Borrar fila', run: () => c().deleteRow().run() },
    { label: '− Col', title: 'Borrar columna', run: () => c().deleteColumn().run() },
    { label: 'Encabezado', title: 'Alternar fila de encabezado', run: () => c().toggleHeaderRow().run() },
    { label: 'Combinar', title: 'Combinar o dividir celdas seleccionadas', run: () => c().mergeOrSplit().run() },
    { label: 'Eliminar tabla', title: 'Eliminar tabla', run: () => c().deleteTable().run(), danger: true },
  ]

  return (
    <BubbleMenu
      editor={editor}
      pluginKey="tableBubble"
      updateDelay={120}
      options={{ placement: 'top-start', offset: 8, flip: true, shift: { padding: 8 } }}
      getReferencedVirtualElement={() => {
        const el = tableElement(editor)
        return el ? { getBoundingClientRect: () => el.getBoundingClientRect(), contextElement: el } : null
      }}
      shouldShow={({ editor: e, state }) =>
        e.isEditable && e.isActive('table') && (state.selection.empty || state.selection instanceof CellSelection)}
    >
      <div className="flex flex-wrap items-center gap-0.5 rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1 shadow-xl" onMouseDown={(e) => e.preventDefault()}>
        {actions.map((a) => (
          <button
            key={a.label}
            type="button"
            title={a.title}
            onClick={a.run}
            className={`rounded-lg px-2 py-1 text-xs font-semibold ${a.danger ? 'text-error hover:bg-error-container/50' : 'text-on-surface hover:bg-surface-container-high'}`}
          >
            {a.label}
          </button>
        ))}
      </div>
    </BubbleMenu>
  )
}
