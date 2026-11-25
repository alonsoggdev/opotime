import { useMemo, useState } from 'react'
import { useReviewHistory } from '../hooks/useStudySession'
import { buildForgettingCurve } from '../utils/forgetting'

const W = 320
const H = 120
const PAD = { top: 8, right: 10, bottom: 20, left: 30 }

function fmt(ms: number) {
  return new Date(ms).toLocaleDateString('es-ES', { day: 'numeric', month: 'short' })
}

// Curva del olvido de un tema: retención estimada desde su primer repaso hasta hoy.
export function ForgettingCurve({ topicId, className = '', compact = false, collapsible = false }: {
  topicId: number
  className?: string
  // Versión pequeña (menos ancho y sin texto de ayuda)
  compact?: boolean
  // Va dentro de un desplegable, cerrado por defecto
  collapsible?: boolean
}) {
  const [open, setOpen] = useState(!collapsible)
  const { data: history, isLoading } = useReviewHistory()
  const curve = useMemo(() => buildForgettingCurve(history?.[topicId] ?? []), [history, topicId])

  if (collapsible && !open) {
    return (
      <button
        type="button"
        onClick={() => setOpen(true)}
        className={`inline-flex items-center gap-1 text-xs font-semibold text-on-surface-variant hover:text-primary transition-colors ${className}`}
      >
        <span className="material-symbols-outlined text-base">expand_more</span>
        Curva del olvido
      </button>
    )
  }

  if (isLoading) {
    return <div className={`h-24 rounded-xl bg-surface-container animate-pulse ${className}`} />
  }

  if (!curve) {
    return (
      <p className={`text-xs text-on-surface-variant ${className}`}>
        Curva del olvido: aún no hay repasos de este tema.
      </p>
    )
  }

  const x = (t: number) => PAD.left + ((t - curve.start) / (curve.end - curve.start)) * (W - PAD.left - PAD.right)
  const y = (r: number) => PAD.top + (1 - r) * (H - PAD.top - PAD.bottom)
  const path = curve.points.map((p, i) => `${i === 0 ? 'M' : 'L'}${x(p.t).toFixed(1)},${y(p.r).toFixed(1)}`).join(' ')
  const pct = Math.round(curve.current * 100)
  const level = pct >= 80 ? 'text-primary' : pct >= 60 ? 'text-tertiary' : 'text-error'

  return (
    <div className={`${compact ? 'max-w-[15rem]' : ''} ${className}`}>
      <div className="flex items-baseline justify-between mb-1">
        {collapsible ? (
          <button
            type="button"
            onClick={() => setOpen(false)}
            className="inline-flex items-center gap-1 text-xs font-semibold text-on-surface-variant hover:text-primary transition-colors"
          >
            <span className="material-symbols-outlined text-base">expand_less</span>
            Curva del olvido
          </button>
        ) : (
          <p className="text-xs font-semibold text-on-surface-variant">Curva del olvido</p>
        )}
        <p className="text-xs text-on-surface-variant">
          Recuerdo estimado hoy: <span className={`font-bold ${level}`}>{pct} %</span>
        </p>
      </div>
      <svg
        viewBox={`0 0 ${W} ${H}`}
        className="w-full h-auto text-primary"
        role="img"
        aria-label={`Curva del olvido: recuerdo estimado hoy del ${pct} %`}
      >
        {[0, 0.5, 1].map((v) => (
          <g key={v} className="text-outline-variant">
            <line x1={PAD.left} x2={W - PAD.right} y1={y(v)} y2={y(v)} stroke="currentColor" strokeWidth="0.5" strokeDasharray={v === 0 ? undefined : '3 3'} />
            <text x={PAD.left - 4} y={y(v) + 3} textAnchor="end" fontSize="8" className="fill-on-surface-variant">{v * 100}%</text>
          </g>
        ))}
        <path d={path} fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinejoin="round" strokeLinecap="round" />
        {curve.markers.map((m, i) => (
          <circle key={i} cx={x(m.t)} cy={y(1)} r="2.5" className={m.score >= 6 ? 'fill-primary' : 'fill-error'}>
            <title>{`${fmt(m.t)} · nota ${m.score}/10`}</title>
          </circle>
        ))}
        <circle cx={x(curve.end)} cy={y(curve.current)} r="3.5" className={`fill-current ${level}`} stroke="white" strokeWidth="1" />
        <text x={PAD.left} y={H - 6} fontSize="8" className="fill-on-surface-variant">{fmt(curve.start)}</text>
        <text x={W - PAD.right} y={H - 6} fontSize="8" textAnchor="end" className="fill-on-surface-variant">Hoy</text>
      </svg>
      {!compact && <p className="text-[10px] text-on-surface-variant/80 leading-snug">
        Estimación a partir de tus repasos. Los puntos son repasos; los rojos, notas por debajo del aprobado.
      </p>}
    </div>
  )
}
