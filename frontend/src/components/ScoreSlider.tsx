import {
  PASS_SCORE,
  SCORE_MAX,
  SCORE_MIN,
  SCORE_STEP,
  formatScoreValue,
  scoreLevel,
  snapScore,
  type ScoreContext,
} from '../utils/scoreScale'

// Slider de autoevaluación 0–10 con medios puntos. Muestra el emoji, la etiqueta y la descripción de la
// nota elegida según el contexto. Con value = null no hay nota todavía (el control queda atenuado).

interface Props {
  value: number | null
  onChange: (value: number | null) => void
  context?: ScoreContext
  // Una sola línea (emoji + slider + nota), para listas de temas
  compact?: boolean
  // Permite volver a "sin nota"
  clearable?: boolean
  // Nota a la que se coloca el control la primera vez que se toca
  initial?: number
}

const TICKS = Array.from({ length: SCORE_MAX - SCORE_MIN + 1 }, (_, i) => i + SCORE_MIN)

export function ScoreSlider({ value, onChange, context = 'review', compact = false, clearable = false, initial = PASS_SCORE }: Props) {
  const hasValue = value !== null
  const shown = hasValue ? value : initial
  const level = scoreLevel(shown, context)

  function step(delta: number) {
    onChange(snapScore((hasValue ? value : initial) + delta))
  }

  const slider = (
    <input
      type="range"
      min={SCORE_MIN}
      max={SCORE_MAX}
      step={SCORE_STEP}
      value={shown}
      aria-label="Nota de 0 a 10"
      aria-valuetext={hasValue ? `${formatScoreValue(shown)} sobre 10, ${level.label}` : 'Sin nota'}
      onChange={(e) => onChange(snapScore(Number(e.target.value)))}
      // Pulsar sobre el control sin moverlo también cuenta como elegir esa nota
      onPointerDown={(e) => { if (!hasValue) onChange(snapScore(Number(e.currentTarget.value))) }}
      className={`flex-1 min-w-0 h-2 cursor-pointer ${hasValue ? level.accentClass : 'accent-outline opacity-50'}`}
    />
  )

  if (compact) {
    return (
      <div className="flex items-center gap-2 min-w-0" title={hasValue ? `${level.label} · ${level.description}` : 'Sin nota'}>
        <span className={`text-lg leading-none w-6 text-center shrink-0 ${hasValue ? '' : 'opacity-30 grayscale'}`}>{level.emoji}</span>
        <div className="w-28 sm:w-36 flex">{slider}</div>
        <span className={`w-8 text-right text-sm font-black tabular-nums shrink-0 ${hasValue ? level.textClass : 'text-on-surface-variant'}`}>
          {hasValue ? formatScoreValue(shown) : '—'}
        </span>
      </div>
    )
  }

  return (
    <div className="space-y-3">
      <div className="flex items-center gap-3 min-h-[3rem]">
        <span className={`text-4xl leading-none shrink-0 ${hasValue ? '' : 'opacity-30 grayscale'}`}>{level.emoji}</span>
        <div className="flex-1 min-w-0">
          {hasValue ? (
            <>
              <p className={`text-sm font-black uppercase tracking-wider leading-tight ${level.textClass}`}>{level.label}</p>
              <p className="text-xs text-on-surface-variant leading-snug">{level.description}</p>
            </>
          ) : (
            <p className="text-sm text-on-surface-variant">Mueve el control para poner nota</p>
          )}
        </div>
        <p className={`shrink-0 font-headline font-black leading-none tabular-nums ${hasValue ? level.textClass : 'text-on-surface-variant'}`}>
          <span className="text-3xl">{hasValue ? formatScoreValue(shown) : '—'}</span>
          <span className="text-sm text-on-surface-variant font-bold"> /10</span>
        </p>
      </div>

      <div className="flex items-center gap-2">
        <button
          type="button"
          onClick={() => step(-SCORE_STEP)}
          disabled={hasValue && value <= SCORE_MIN}
          aria-label="Bajar medio punto"
          className="w-8 h-8 rounded-full bg-surface-container text-on-surface-variant flex items-center justify-center hover:bg-surface-container-high active:scale-90 transition-all disabled:opacity-30 shrink-0"
        >
          <span className="material-symbols-outlined text-base">remove</span>
        </button>
        {slider}
        <button
          type="button"
          onClick={() => step(SCORE_STEP)}
          disabled={hasValue && value >= SCORE_MAX}
          aria-label="Subir medio punto"
          className="w-8 h-8 rounded-full bg-surface-container text-on-surface-variant flex items-center justify-center hover:bg-surface-container-high active:scale-90 transition-all disabled:opacity-30 shrink-0"
        >
          <span className="material-symbols-outlined text-base">add</span>
        </button>
      </div>

      <div className="flex items-center justify-between px-10 -mt-1" aria-hidden>
        {TICKS.map((n) => (
          <span key={n} className={`text-[10px] tabular-nums w-0 flex justify-center ${n === PASS_SCORE ? 'font-bold text-on-surface-variant' : 'text-on-surface-variant/60'}`}>
            {n}
          </span>
        ))}
      </div>

      {clearable && hasValue && (
        <button type="button" onClick={() => onChange(null)} className="text-xs font-semibold text-on-surface-variant hover:text-error transition-colors">
          Quitar nota
        </button>
      )}
    </div>
  )
}
