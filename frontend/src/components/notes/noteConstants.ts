// Paleta de colores del editor (la misma idea que Notion: un tono suave de fondo y otro de texto)

export interface NoteColor {
  name: string
  // null = quitar el color
  value: string | null
  // Color con el que se pinta la muestra en el selector
  swatch: string
}

export const TEXT_COLORS: NoteColor[] = [
  { name: 'Por defecto', value: null, swatch: '#1a1c1d' },
  { name: 'Gris', value: '#787774', swatch: '#787774' },
  { name: 'Marrón', value: '#9f6b53', swatch: '#9f6b53' },
  { name: 'Naranja', value: '#d9730d', swatch: '#d9730d' },
  { name: 'Amarillo', value: '#cb912f', swatch: '#cb912f' },
  { name: 'Verde', value: '#448361', swatch: '#448361' },
  { name: 'Azul', value: '#337ea9', swatch: '#337ea9' },
  { name: 'Morado', value: '#9065b0', swatch: '#9065b0' },
  { name: 'Rosa', value: '#c14c8a', swatch: '#c14c8a' },
  { name: 'Rojo', value: '#d44c47', swatch: '#d44c47' },
]

export const HIGHLIGHT_COLORS: NoteColor[] = [
  { name: 'Sin resaltado', value: null, swatch: '#ffffff' },
  { name: 'Gris', value: '#ebeced', swatch: '#ebeced' },
  { name: 'Marrón', value: '#e9e5e3', swatch: '#e9e5e3' },
  { name: 'Naranja', value: '#faebdd', swatch: '#faebdd' },
  { name: 'Amarillo', value: '#fdecc8', swatch: '#fdecc8' },
  { name: 'Verde', value: '#dbeddb', swatch: '#dbeddb' },
  { name: 'Azul', value: '#d3e5ef', swatch: '#d3e5ef' },
  { name: 'Morado', value: '#e8deee', swatch: '#e8deee' },
  { name: 'Rosa', value: '#f5e0e9', swatch: '#f5e0e9' },
  { name: 'Rojo', value: '#ffe2dd', swatch: '#ffe2dd' },
]

export type CalloutTone = 'neutral' | 'info' | 'idea' | 'success' | 'warning' | 'danger' | 'purple'

export const CALLOUT_TONES: { value: CalloutTone; label: string; dot: string }[] = [
  { value: 'neutral', label: 'Gris', dot: '#b9b8c6' },
  { value: 'info', label: 'Azul', dot: '#6c9bf2' },
  { value: 'idea', label: 'Amarillo', dot: '#f0c53d' },
  { value: 'success', label: 'Verde', dot: '#5bbd83' },
  { value: 'warning', label: 'Naranja', dot: '#f2994a' },
  { value: 'danger', label: 'Rojo', dot: '#e5645f' },
  { value: 'purple', label: 'Morado', dot: '#9b7fe0' },
]

// Callouts pensados para estudiar: cada uno con su icono y color
export const CALLOUT_PRESETS: { id: string; label: string; description: string; icon: string; tone: CalloutTone; keywords: string[] }[] = [
  { id: 'note', label: 'Nota', description: 'Un aviso o comentario', icon: '📝', tone: 'neutral', keywords: ['nota', 'aviso', 'callout'] },
  { id: 'important', label: 'Importante', description: 'Lo que no puede faltar en el examen', icon: '📌', tone: 'info', keywords: ['importante', 'clave', 'examen'] },
  { id: 'definition', label: 'Definición', description: 'Concepto o definición legal', icon: '📖', tone: 'purple', keywords: ['definicion', 'concepto', 'significa'] },
  { id: 'idea', label: 'Truco para recordar', description: 'Regla mnemotécnica', icon: '💡', tone: 'idea', keywords: ['truco', 'regla', 'mnemotecnia', 'recordar', 'idea'] },
  { id: 'warning', label: 'Ojo, cuidado', description: 'Excepción o error típico', icon: '⚠️', tone: 'warning', keywords: ['cuidado', 'ojo', 'excepcion', 'trampa', 'atencion'] },
  { id: 'summary', label: 'Resumen', description: 'Idea principal del apartado', icon: '✅', tone: 'success', keywords: ['resumen', 'conclusion'] },
]

export const CALLOUT_EMOJIS = [
  '💡', '📌', '📝', '📖', '⚠️', '✅', '❌', '❗', '❓', '⭐',
  '🔥', '🧠', '⚖️', '📜', '🏛️', '📅', '⏰', '🔑', '🎯', '🚨',
  '👉', '📎', '💬', '🔍', '📊', '🗂️', '🧾', '🏷️', '🔔', '🌟',
]
