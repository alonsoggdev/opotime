import { useCallback, useEffect, useRef } from 'react'
import type { RefObject } from 'react'
import { formatCountdown } from '../hooks/useSessionClock'
import type { SessionClock } from '../hooks/useSessionClock'

const MOVE_MS = 600
const HOLD_MS = 3500
const EASING = 'cubic-bezier(0.22, 1, 0.36, 1)'

// Transformación que lleva la tarjeta, centrada en la pantalla, al sitio y ancho del panel
function atPanel(overlay: HTMLElement, card: HTMLElement, panel: HTMLElement): string {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return 'none'
  const from = overlay.getBoundingClientRect()
  const to = panel.getBoundingClientRect()
  const x = to.left + to.width / 2 - (from.left + from.width / 2)
  const y = to.top + to.height / 2 - (from.top + from.height / 2)
  return `translate(${x}px, ${y}px) scale(${to.width / card.offsetWidth})`
}

// Al cambiar de fase, el panel del temporizador viaja al centro en grande unos segundos y vuelve a su sitio.
// Un clic lo devuelve antes.
export function PhaseSpotlight({ clock, panelRef }: { clock: SessionClock; panelRef: RefObject<HTMLDivElement | null> }) {
  const { pomodoro, isBreak, phaseMessage, closeSpotlight } = clock
  const overlayRef  = useRef<HTMLDivElement>(null)
  const backdropRef = useRef<HTMLDivElement>(null)
  const cardRef     = useRef<HTMLDivElement>(null)
  const animations  = useRef<Animation[]>([])
  const leaving     = useRef(false)

  const leave = useCallback(() => {
    const overlay = overlayRef.current, backdrop = backdropRef.current, card = cardRef.current, panel = panelRef.current
    if (leaving.current || !overlay || !backdrop || !card || !panel) return
    leaving.current = true
    // Parte de donde esté, por si se cierra antes de llegar al centro
    const { transform, opacity } = getComputedStyle(card)
    const dim = getComputedStyle(backdrop).opacity
    const hidden = getComputedStyle(panel).opacity
    animations.current.forEach((a) => a.cancel())
    const timing: KeyframeAnimationOptions = { duration: MOVE_MS, easing: EASING, fill: 'both' }
    const move = card.animate([{ transform }, { transform: atPanel(overlay, card, panel) }], timing)
    animations.current = [
      move,
      card.animate([{ opacity }, { opacity, offset: 0.5 }, { opacity: 0 }], { duration: MOVE_MS, fill: 'both' }),
      backdrop.animate([{ opacity: dim }, { opacity: 0 }], timing),
      panel.animate([{ opacity: hidden }, { opacity: hidden, offset: 0.4 }, { opacity: 1 }], { duration: MOVE_MS, fill: 'both' }),
    ]
    move.onfinish = closeSpotlight
  }, [closeSpotlight, panelRef])

  useEffect(() => {
    const overlay = overlayRef.current, backdrop = backdropRef.current, card = cardRef.current, panel = panelRef.current
    if (!overlay || !backdrop || !card || !panel) return
    leaving.current = false
    const timing: KeyframeAnimationOptions = { duration: MOVE_MS, easing: EASING, fill: 'both' }
    animations.current = [
      card.animate([{ transform: atPanel(overlay, card, panel) }, { transform: 'none' }], timing),
      card.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200, fill: 'both' }),
      backdrop.animate([{ opacity: 0 }, { opacity: 1 }], timing),
      panel.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200, fill: 'both' }),
    ]
    const timer = setTimeout(leave, MOVE_MS + HOLD_MS)
    return () => {
      clearTimeout(timer)
      animations.current.forEach((a) => a.cancel())
    }
  }, [leave, panelRef])

  if (!pomodoro) return null

  return (
    // Los lectores de pantalla ya tienen el aviso del panel
    <div ref={overlayRef} aria-hidden="true" onClick={leave} className="fixed inset-0 z-[60] flex items-center justify-center p-4">
      <div ref={backdropRef} className="absolute inset-0 bg-black/40" />
      <div
        ref={cardRef}
        className={`relative w-full max-w-xl bg-surface-container-lowest rounded-3xl shadow-2xl border overflow-hidden text-center ${isBreak ? 'border-tertiary/30' : 'border-outline-variant/50'}`}
      >
        <div className={`h-2 ${isBreak ? 'bg-tertiary' : 'signature-gradient'}`} />
        <div className="px-6 py-10 md:py-14">
          <p className={`text-lg md:text-xl font-black uppercase tracking-widest ${isBreak ? 'text-tertiary' : 'text-primary'}`}>
            {pomodoro.phase.label}
          </p>
          <p className={`my-3 text-8xl md:text-9xl font-black font-headline tracking-tighter tabular-nums ${isBreak ? 'text-tertiary' : 'text-on-surface'}`}>
            {formatCountdown(pomodoro.secondsLeft)}
          </p>
          <p className="text-lg md:text-xl font-semibold text-on-surface">{phaseMessage}</p>
        </div>
      </div>
    </div>
  )
}
