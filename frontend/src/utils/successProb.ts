// ─── Probabilidad de éxito (distribución hipergeométrica) ────────────────────

function logChoose(n: number, k: number): number {
  if (k < 0 || k > n) return -Infinity
  if (k === 0 || k === n) return 0
  const top = Math.min(k, n - k)
  let r = 0
  for (let i = 0; i < top; i++) r += Math.log(n - i) - Math.log(i + 1)
  return r
}

export function calcSuccessProb(total: number, mastered: number, drawn: number, toDevelop: number): number {
  if (total <= 0 || drawn <= 0 || toDevelop <= 0 || drawn > total) return 0
  if (mastered <= 0) return 0
  if (mastered >= total) return 1
  // P(X >= D) = 1 - P(X < D)
  const logDenom = logChoose(total, drawn)
  let probFailure = 0
  for (let x = 0; x < toDevelop; x++) {
    const logNum = logChoose(mastered, x) + logChoose(total - mastered, drawn - x)
    if (isFinite(logNum)) probFailure += Math.exp(logNum - logDenom)
  }
  return Math.max(0, Math.min(1, 1 - probFailure))
}
