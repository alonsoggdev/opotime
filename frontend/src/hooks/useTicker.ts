import { useEffect, useState } from 'react'

// Reloj de 1 s que no se ralentiza con la pestaña en segundo plano: los navegadores frenan
// los timers de la página oculta (hasta 1 vez por minuto), pero no los de un Web Worker.
// Si no hay Worker, se usa un setInterval normal.
export function useTicker(active: boolean): number {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (!active) return
    const tick = () => setNow(Date.now())

    let worker: Worker | null = null
    let url: string | null = null
    let interval: ReturnType<typeof setInterval> | null = null

    try {
      url = URL.createObjectURL(new Blob(['setInterval(()=>postMessage(0),1000)'], { type: 'text/javascript' }))
      worker = new Worker(url)
      worker.onmessage = tick
      worker.onerror = () => {
        worker?.terminate()
        worker = null
        if (!interval) interval = setInterval(tick, 1000)
      }
    } catch {
      interval = setInterval(tick, 1000)
    }

    // Al volver a la pestaña se refresca al instante
    document.addEventListener('visibilitychange', tick)

    return () => {
      document.removeEventListener('visibilitychange', tick)
      worker?.terminate()
      if (url) URL.revokeObjectURL(url)
      if (interval) clearInterval(interval)
    }
  }, [active])

  return now
}
