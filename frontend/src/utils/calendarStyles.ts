import type { DayType } from '../services/studyPlan'

// Colores e iconos de cada tipo de día del calendario de estudio
export const DAY_TYPE_STYLE: Record<DayType, { cell: string; dot: string; icon: string; short: string }> = {
  nuevo:             { cell: 'bg-indigo-50 border-indigo-200 text-indigo-950 dark:bg-indigo-500/15 dark:border-indigo-400/30 dark:text-indigo-100',   dot: 'bg-indigo-500',  icon: 'auto_stories',   short: 'Nuevo' },
  repaso:            { cell: 'bg-sky-50 border-sky-200 text-sky-950 dark:bg-sky-500/15 dark:border-sky-400/30 dark:text-sky-100',            dot: 'bg-sky-500',     icon: 'replay',         short: 'Repaso' },
  simulacro_bloque:  { cell: 'bg-amber-50 border-amber-300 text-amber-950 dark:bg-amber-500/15 dark:border-amber-400/40 dark:text-amber-100',      dot: 'bg-amber-500',   icon: 'quiz',           short: 'Sim. bloque' },
  repaso_bloque:     { cell: 'bg-teal-50 border-teal-200 text-teal-950 dark:bg-teal-500/15 dark:border-teal-400/30 dark:text-teal-100',         dot: 'bg-teal-500',    icon: 'layers',         short: 'Rep. bloque' },
  simulacro_parcial: { cell: 'bg-orange-100 border-orange-300 text-orange-950 dark:bg-orange-500/20 dark:border-orange-400/40 dark:text-orange-100',  dot: 'bg-orange-500',  icon: 'timer',          short: 'Simulacro' },
  repaso_fallos:     { cell: 'bg-rose-50 border-rose-200 text-rose-950 dark:bg-rose-500/15 dark:border-rose-400/30 dark:text-rose-100',         dot: 'bg-rose-500',    icon: 'error_outline',  short: 'Fallos' },
  caso_practico:     { cell: 'bg-violet-50 border-violet-200 text-violet-950 dark:bg-violet-500/15 dark:border-violet-400/30 dark:text-violet-100',   dot: 'bg-violet-500',  icon: 'cases',          short: 'Caso' },
  descanso:          { cell: 'bg-surface-container-low border-transparent text-outline', dot: 'bg-outline-variant', icon: 'bedtime', short: 'Descanso' },
  festivo:           { cell: 'bg-emerald-50 border-emerald-200 text-emerald-900 dark:bg-emerald-500/15 dark:border-emerald-400/30 dark:text-emerald-100', dot: 'bg-emerald-500', icon: 'celebration',   short: 'Festivo' },
  examen:            { cell: 'bg-red-600 border-red-700 text-white dark:bg-red-700 dark:border-red-500',             dot: 'bg-red-600',     icon: 'flag',           short: 'EXAMEN' },
}
