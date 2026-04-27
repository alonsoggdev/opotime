import { useAuth } from '../context/AuthContext'
import { navigate } from '../router'

const features = [
  'Algoritmo de repaso inteligente',
  'Acceso multiplataforma',
  'Soporte estándar',
  'Análisis de progreso avanzado',
  'Gestión de simulacros',
  'Exportación de datos',
]

const faqs = [
  {
    q: '¿Por qué el precio es tan bajo?',
    a: 'Estamos en fase Beta. Queremos que los primeros opositores nos ayuden a perfeccionar el sistema. A cambio, garantizamos este precio reducido de por vida para quienes se unan ahora.',
  },
  {
    q: '¿Puedo cancelar mi suscripción?',
    a: 'Sí, puedes cancelar en cualquier momento desde tu panel de ajustes. Mantendrás el acceso hasta que finalice tu periodo de facturación actual.',
  },
  {
    q: '¿Qué métodos de pago aceptáis?',
    a: 'Aceptamos todas las tarjetas de crédito y débito principales a través de nuestra pasarela segura Stripe, así como PayPal y Google Pay.',
  },
]

export function Subscription() {
  const { access, logout } = useAuth()

  async function handleLogout() {
    await logout()
    navigate('/login')
  }

  return (
    <div className="bg-surface text-on-surface min-h-screen">

      {/* Blobs decorativos de fondo */}
      <div className="fixed top-1/4 -left-20 w-96 h-96 bg-primary/5 rounded-full blur-3xl -z-10 pointer-events-none" />
      <div className="fixed bottom-1/4 -right-20 w-96 h-96 bg-tertiary/5 rounded-full blur-3xl -z-10 pointer-events-none" />

      {/* Botón de logout en esquina */}
      <div className="fixed top-4 right-4 z-10">
        <button
          type="button"
          onClick={handleLogout}
          className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-surface-container text-on-surface-variant text-sm font-semibold hover:bg-surface-container-high transition-colors"
        >
          <span className="material-symbols-outlined text-base">logout</span>
          Cerrar sesión
        </button>
      </div>

      <main className="pt-24 pb-24 px-6">

        {/* Hero */}
        <section className="max-w-4xl mx-auto text-center mb-16">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-tertiary-fixed text-on-tertiary-fixed text-xs font-bold tracking-widest mb-6">
            <span
              className="material-symbols-outlined text-sm"
              style={{ fontVariationSettings: "'FILL' 1" }}
            >
              rocket_launch
            </span>
            OFERTA BETA · TIEMPO LIMITADO
          </div>
          <h1 className="font-headline text-5xl md:text-6xl font-extrabold tracking-tight mb-6 text-on-surface">
            Elige tu plan de éxito
          </h1>
          <p className="text-xl text-on-surface-variant max-w-2xl mx-auto">
            {access?.trial_ends_at
              ? `Tu periodo de prueba terminó el ${new Date(access.trial_ends_at).toLocaleDateString('es-ES', { day: 'numeric', month: 'long', year: 'numeric' })}. Suscríbete para continuar.`
              : 'Acceso total al sistema inteligente de planificación de estudio para opositores.'}
          </p>
        </section>

        {/* Tarjetas de precio */}
        <section className="max-w-6xl mx-auto grid grid-cols-1 md:grid-cols-2 gap-8 items-stretch">

          {/* Plan Mensual */}
          <div className="flex flex-col bg-surface-container-lowest rounded-xl p-8 transition-transform hover:-translate-y-1">
            <div className="mb-8">
              <h3 className="font-headline text-lg font-bold text-on-surface-variant mb-2">Mensual</h3>
              <div className="flex items-baseline gap-2">
                <span className="text-4xl font-extrabold text-on-surface">9,99€</span>
                <span className="text-on-surface-variant text-lg">/mes</span>
              </div>
            </div>
            <ul className="flex-grow space-y-5 mb-10">
              {features.map((f) => (
                <li key={f} className="flex items-start gap-3">
                  <span className="material-symbols-outlined text-primary mt-0.5">check_circle</span>
                  <span className="text-on-surface-variant font-medium">{f}</span>
                </li>
              ))}
            </ul>
            <button
              type="button"
              onClick={() => undefined}
              className="w-full py-4 rounded-xl font-bold border-2 border-outline-variant text-on-surface hover:bg-surface-container-high transition-all active:scale-95"
            >
              Comenzar mensual
            </button>
          </div>

          {/* Plan Anual — destacado */}
          <div className="relative flex flex-col bg-surface-container-lowest rounded-xl p-8 border-2 border-primary-container shadow-xl transition-transform hover:-translate-y-1">
            <div className="absolute -top-4 left-1/2 -translate-x-1/2 signature-gradient text-on-primary text-[10px] uppercase tracking-widest font-black px-4 py-1.5 rounded-full shadow-lg whitespace-nowrap">
              Recomendado · Mejor precio
            </div>
            <div className="mb-8">
              <div className="flex justify-between items-start">
                <h3 className="font-headline text-lg font-bold text-primary mb-2">Anual</h3>
                <span className="bg-secondary-container text-on-secondary-container text-[10px] font-bold px-2 py-0.5 rounded uppercase">
                  Ahorra 2 meses
                </span>
              </div>
              <div className="flex items-baseline gap-2">
                <span className="text-4xl font-extrabold text-on-surface">99,99€</span>
                <span className="text-on-surface-variant text-lg">/año</span>
              </div>
              <p className="text-sm text-tertiary font-bold mt-1">≈ 8,33€/mes</p>
            </div>
            <ul className="flex-grow space-y-5 mb-10">
              {features.map((f) => (
                <li key={f} className="flex items-start gap-3">
                  <span className="material-symbols-outlined text-primary mt-0.5">check_circle</span>
                  <span className="text-on-surface-variant font-medium">{f}</span>
                </li>
              ))}
            </ul>
            <button
              type="button"
              onClick={() => undefined}
              className="signature-gradient w-full py-4 rounded-xl font-bold text-on-primary shadow-lg shadow-primary/20 transition-all hover:opacity-90 active:scale-95"
            >
              Suscribirme ahora
            </button>
          </div>
        </section>

        {/* FAQ */}
        <section className="max-w-4xl mx-auto mt-24">
          <h2 className="font-headline text-3xl font-extrabold text-center mb-12 text-on-surface">
            Preguntas frecuentes
          </h2>
          <div className="space-y-4">
            {faqs.map((faq) => (
              <div key={faq.q} className="bg-surface-container-low p-6 rounded-xl">
                <h4 className="font-headline font-bold text-lg mb-2 text-on-surface">{faq.q}</h4>
                <p className="text-on-surface-variant leading-relaxed">{faq.a}</p>
              </div>
            ))}
          </div>
        </section>

      </main>
    </div>
  )
}
