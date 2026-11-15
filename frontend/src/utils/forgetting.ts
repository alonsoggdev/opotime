import type { ReviewHistoryEntry } from '../services/topicReviews'

// Modelo de olvido exponencial R(t) = e^(-t/S). El SM-2 programa el siguiente repaso cuando
// el recuerdo ronda el 90 %, así que la estabilidad S de cada repaso sale de su intervalo.
const RETENTION_AT_REVIEW = 0.9
const DAY_MS = 86_400_000

export interface CurvePoint { t: number; r: number }
export interface CurveMarker { t: number; score: number; source: string }

export interface ForgettingCurveData {
  points: CurvePoint[]
  markers: CurveMarker[]
  start: number
  end: number
  // Retención estimada hoy (0-1)
  current: number
}

// El servidor devuelve "YYYY-MM-DD HH:MM:SS" sin zona horaria (UTC)
function toMs(s: string): number {
  return new Date(s.replace(' ', 'T') + 'Z').getTime()
}

export function stability(intervalDays: number): number {
  return Math.max(intervalDays, 1) / -Math.log(RETENTION_AT_REVIEW)
}

// Curva en diente de sierra: cae con el tiempo y vuelve a 100 % en cada repaso.
export function buildForgettingCurve(history: ReviewHistoryEntry[], now = Date.now()): ForgettingCurveData | null {
  if (history.length === 0) return null

  const reviews = history
    .map((h) => ({ t: toMs(h.reviewed_at), s: stability(h.interval_days), score: h.performance_score, source: h.source }))
    .sort((a, b) => a.t - b.t)

  const start = reviews[0].t
  const end = Math.max(now, start + DAY_MS)
  const points: CurvePoint[] = []
  const STEPS_PER_SEGMENT = 24

  reviews.forEach((rev, i) => {
    const segEnd = Math.min(i + 1 < reviews.length ? reviews[i + 1].t : end, end)
    const span = Math.max(segEnd - rev.t, 0)
    for (let k = 0; k <= STEPS_PER_SEGMENT; k++) {
      const t = rev.t + (span * k) / STEPS_PER_SEGMENT
      points.push({ t, r: Math.exp(-(t - rev.t) / DAY_MS / rev.s) })
    }
  })

  const last = reviews[reviews.length - 1]
  const current = Math.exp(-Math.max(now - last.t, 0) / DAY_MS / last.s)

  return {
    points,
    markers: reviews.map((r) => ({ t: r.t, score: r.score, source: r.source })),
    start,
    end,
    current,
  }
}
