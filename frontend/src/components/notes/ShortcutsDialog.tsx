import { useEffect } from 'react'
import { MOD } from './noteUtils'

const SECTIONS: { title: string; rows: [string, string][] }[] = [
  {
    title: 'Escribir',
    rows: [
      ['/', 'Menú de bloques (títulos, listas, tabla, destacados…)'],
      ['@', 'Enlazar otro tema'],
      [`${MOD} + K`, 'Con texto seleccionado: enlace web · Sin selección: buscar apuntes'],
      [`${MOD} + Shift + K`, 'Con texto seleccionado: enlazarlo a una frase de otro tema o anexo'],
      [`${MOD} + \\`, 'Plegar o desplegar la lista de temas y anexos'],
      ['Enter dos veces', 'Salir de un destacado, cita o lista'],
      ['Tab / Shift + Tab', 'En listas: sangrar o reducir un elemento'],
    ],
  },
  {
    title: 'Formato',
    rows: [
      [`${MOD} + B / I / U`, 'Negrita, cursiva, subrayado'],
      [`${MOD} + Shift + S`, 'Tachado'],
      [`${MOD} + E`, 'Código en línea'],
      [`${MOD} + Shift + H`, 'Resaltar'],
      [`${MOD} + Alt + 1 / 2 / 3`, 'Título 1, 2, 3'],
      [`${MOD} + Shift + 7 / 8 / 9`, 'Lista numerada, con viñetas, de tareas'],
    ],
  },
  {
    title: 'Bloques',
    rows: [
      ['Esc', 'Seleccionar el bloque actual'],
      [`${MOD} + D`, 'Duplicar bloque'],
      [`${MOD} + Intro`, 'Abrir o cerrar el título desplegable'],
      ['Tab / Shift + Tab', 'Meter un bloque en el desplegable de arriba / sacarlo'],
      [`${MOD} + Shift + ↑ / ↓`, 'Mover bloque'],
      ['⋮⋮ (a la izquierda)', 'Arrastrar bloque · clic para su menú'],
      [`${MOD} + Z / ${MOD} + Shift + Z`, 'Deshacer / rehacer'],
    ],
  },
  {
    title: 'Markdown al escribir',
    rows: [
      ['# , ## , ###  + espacio', 'Títulos'],
      ['- , * , 1.  + espacio', 'Listas'],
      ['[ ]  + espacio', 'Lista de tareas'],
      ['>  + espacio', 'Cita'],
      ['>#  ,  >##  ,  >###  + espacio', 'Título 1, 2 o 3 desplegable'],
      ['``` , ---', 'Bloque de código, divisor'],
      ['**negrita** , *cursiva* , `código`', 'Formato en línea'],
    ],
  },
]

export function ShortcutsDialog({ onClose }: { onClose: () => void }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose])

  return (
    <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose}>
      <div className="max-h-[85vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-surface-container-lowest p-6 shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <div className="mb-4 flex items-center justify-between">
          <h2 className="font-headline text-lg font-extrabold text-on-surface">Atajos y trucos del editor</h2>
          <button type="button" onClick={onClose} className="rounded-lg p-1 text-on-surface-variant hover:bg-surface-container-high">
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>
        <div className="grid gap-6 sm:grid-cols-2">
          {SECTIONS.map((section) => (
            <div key={section.title}>
              <p className="mb-2 text-xs font-bold uppercase tracking-wide text-primary">{section.title}</p>
              <dl className="space-y-2">
                {section.rows.map(([keys, text]) => (
                  <div key={keys} className="text-sm">
                    <dt className="font-mono text-[12px] font-semibold text-on-surface">{keys}</dt>
                    <dd className="text-on-surface-variant">{text}</dd>
                  </div>
                ))}
              </dl>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
