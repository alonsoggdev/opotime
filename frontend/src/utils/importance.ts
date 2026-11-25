import type { TopicImportance, UserTopic } from '../types'

export const IMPORTANCE_OPTIONS: { value: TopicImportance; label: string; icon: string; cls: string }[] = [
  { value: 3, label: 'Alta',  icon: 'keyboard_double_arrow_up', cls: 'bg-error-container text-on-error-container' },
  { value: 2, label: 'Media', icon: 'drag_handle',              cls: 'bg-tertiary-fixed text-on-tertiary-fixed' },
  { value: 1, label: 'Baja',  icon: 'keyboard_arrow_down',      cls: 'bg-surface-container-high text-on-surface-variant' },
]

// Nota breve que se muestra junto al selector de importancia
export const IMPORTANCE_NOTE =
  'Opcional. Marca como importantes los temas que más caen en el examen o que más pesan en la nota: ' +
  'se repasarán más a menudo y tendrán prioridad en tu plan diario. Los de importancia baja se espacian más.'

export function importanceOf(topic: Pick<UserTopic, 'importance'>): TopicImportance | null {
  const n = Number(topic.importance)
  return n === 1 || n === 2 || n === 3 ? n : null
}

// Para ordenar: sin importancia indicada cuenta como media
export function importanceRank(topic: Pick<UserTopic, 'importance'>): number {
  return importanceOf(topic) ?? 2
}
