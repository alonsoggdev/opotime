import { useEffect, useState } from 'react'
import { withBase } from '../basePath'
import { DEMO_BLOCKED_EVENT, leaveDemo } from '../demo/mode'

const register = () => leaveDemo(withBase('/register'))

// Aviso fijo de la demo: deja claro que los datos son inventados y lleva al registro
export function DemoBanner() {
  const [blocked, setBlocked] = useState(false)

  useEffect(() => {
    let timer: number | undefined
    const onBlocked = () => {
      setBlocked(true)
      window.clearTimeout(timer)
      timer = window.setTimeout(() => setBlocked(false), 5000)
    }
    window.addEventListener(DEMO_BLOCKED_EVENT, onBlocked)
    return () => {
      window.removeEventListener(DEMO_BLOCKED_EVENT, onBlocked)
      window.clearTimeout(timer)
    }
  }, [])

  return (
    <>
      <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-primary text-on-primary px-4 py-2.5 text-sm print:hidden">
        <p>
          <strong>Estás en la demo.</strong> Los datos son inventados y nada de lo que hagas se guarda.
        </p>
        <button type="button" onClick={register} className="rounded-lg bg-on-primary text-primary font-bold px-3 py-1.5 text-xs hover:opacity-90 active:scale-95 transition-all">
          Crear mi cuenta gratis
        </button>
      </div>
      {blocked && (
        <div role="status" className="fixed bottom-4 left-4 right-24 sm:right-auto sm:max-w-sm z-[60] rounded-2xl bg-inverse-surface text-inverse-on-surface shadow-2xl px-4 py-3 text-sm">
          En la demo esto no se puede cambiar.{' '}
          <button type="button" onClick={register} className="font-bold underline underline-offset-4">Crea tu cuenta gratis</button>
        </div>
      )}
    </>
  )
}
