// Escala de autoevaluación común: nota de 0 a 10 en pasos de medio punto.
//
// Cada punto entero tiene un emoji, una etiqueta y una descripción; los medios puntos heredan los del
// entero inferior (6,5 se lee como "Bien"). La descripción cambia según lo que se esté evaluando.
// El backend acepta exactamente estos valores (0, 0.5, 1 … 10) y el SM-2 los usa con 6 como aprobado.

export const SCORE_MIN = 0
export const SCORE_MAX = 10
export const SCORE_STEP = 0.5
// Mínimo para considerar un recuerdo/resolución exitosa (el 3 del SM-2 estándar, sobre 10)
export const PASS_SCORE = 6

// repaso de un tema · caso práctico · sesión de idioma · tema desarrollado en un simulacro
export type ScoreContext = 'review' | 'case' | 'language' | 'development'

type Tone = 'error' | 'tertiary' | 'secondary' | 'primary'

const LEVELS: { emoji: string; label: string; tone: Tone }[] = [
  { emoji: '😶', label: 'Nada',          tone: 'error' },
  { emoji: '😟', label: 'Casi nada',     tone: 'error' },
  { emoji: '😕', label: 'Muy poco',      tone: 'error' },
  { emoji: '🤔', label: 'Poco',          tone: 'error' },
  { emoji: '😐', label: 'Regular',       tone: 'tertiary' },
  { emoji: '😬', label: 'Justo',         tone: 'tertiary' },
  { emoji: '🙂', label: 'Bien',          tone: 'secondary' },
  { emoji: '😌', label: 'Bastante bien', tone: 'secondary' },
  { emoji: '😊', label: 'Muy bien',      tone: 'primary' },
  { emoji: '😄', label: 'Casi perfecto', tone: 'primary' },
  { emoji: '🤩', label: 'Perfecto',      tone: 'primary' },
]

const DESCRIPTIONS: Record<ScoreContext, string[]> = {
  review: [
    'No lo recordé en absoluto',
    'Solo reconocí de qué iba el tema',
    'Recordé apenas fragmentos',
    'Recordé ideas sueltas, sin hilo',
    'Con mucha dificultad',
    'Con bastante esfuerzo y varias lagunas',
    'Con algo de esfuerzo',
    'Con esfuerzo moderado, pocas dudas',
    'Con pequeño esfuerzo',
    'Con muy poco esfuerzo',
    'Sin ningún esfuerzo',
  ],
  case: [
    'No supe resolverlo',
    'Solo esbocé algo sin rumbo',
    'Planteamiento equivocado',
    'Entendí el supuesto pero la solución fallaba',
    'Resolución incompleta o con errores graves',
    'Resuelto, con errores importantes',
    'Resuelto, con algún error de peso',
    'Bien resuelto, con fallos menores',
    'Bien planteado y razonado',
    'Casi sin fallos, muy bien argumentado',
    'Resolución completa y sin errores',
  ],
  language: [
    'No pude hacer la actividad',
    'Solo entendí o dije palabras sueltas',
    'Entendí o me expresé muy poco',
    'Seguí a duras penas, con muchos errores',
    'Con mucha dificultad y errores frecuentes',
    'Me defendí, pero con fallos importantes',
    'Aceptable, con errores que no impiden entender',
    'Fluido en general, con algún error',
    'Con soltura y pocos errores',
    'Casi sin errores y con naturalidad',
    'Sin errores y con total naturalidad',
  ],
  development: [
    'Lo dejé en blanco',
    'Solo escribí el título o una idea suelta',
    'Un esquema muy incompleto',
    'Faltaban apartados clave y había errores',
    'Desarrollo flojo, con huecos importantes',
    'Cubrí lo básico, con lagunas y poca estructura',
    'Desarrollo correcto, con algunas lagunas',
    'Completo, con algún detalle sin precisar',
    'Completo y bien estructurado',
    'Muy completo, con precisión y ejemplos',
    'Desarrollo redondo: completo, preciso y ordenado',
  ],
}

// Clases completas (no se construyen con interpolación para que Tailwind las detecte)
const TONE_CLASSES: Record<Tone, { text: string; accent: string }> = {
  error:     { text: 'text-error',     accent: 'accent-error' },
  tertiary:  { text: 'text-tertiary',  accent: 'accent-tertiary' },
  secondary: { text: 'text-secondary', accent: 'accent-secondary' },
  primary:   { text: 'text-primary',   accent: 'accent-primary' },
}

export interface ScoreLevel {
  emoji: string
  label: string
  description: string
  textClass: string
  accentClass: string
}

export function scoreLevel(score: number, context: ScoreContext = 'review'): ScoreLevel {
  const index = Math.min(Math.max(Math.floor(score), SCORE_MIN), SCORE_MAX)
  const level = LEVELS[index]
  return {
    emoji: level.emoji,
    label: level.label,
    description: DESCRIPTIONS[context][index],
    textClass: TONE_CLASSES[level.tone].text,
    accentClass: TONE_CLASSES[level.tone].accent,
  }
}

// "7" o "7,5": la API devuelve los decimales como texto ("7.5") y solo se muestra el medio punto si lo hay
export function formatScoreValue(score: number | string): string {
  const n = Number(score)
  if (!Number.isFinite(n)) return '—'
  return Number.isInteger(n) ? String(n) : n.toFixed(1).replace('.', ',')
}

// Ajusta cualquier número al medio punto más cercano dentro de 0–10
export function snapScore(value: number): number {
  const snapped = Math.round(value / SCORE_STEP) * SCORE_STEP
  return Math.min(Math.max(snapped, SCORE_MIN), SCORE_MAX)
}
