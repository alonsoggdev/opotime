import { useState, useEffect } from 'react'
import { getFaqs, sendSupportMessage } from '../services/help'
import type { Faq } from '../types'
import changelog from '../data/changelog.json'

interface ChangelogEntry {
  version: string
  date: string
  description: string
}

function FaqItem({ faq }: { faq: Faq }) {
  const [open, setOpen] = useState(false)

  return (
    <div className="border border-outline-variant/50 rounded-2xl overflow-hidden">
      <button
        type="button"
        onClick={() => setOpen(!open)}
        className="w-full flex items-center justify-between gap-4 px-5 py-4 text-left bg-surface-container-lowest hover:bg-surface-container active:bg-surface-container-high transition-colors"
      >
        <span className="text-sm font-semibold text-on-surface">{faq.question}</span>
        <span
          className="material-symbols-outlined text-on-surface-variant text-xl shrink-0 transition-transform duration-200"
          style={open ? { transform: 'rotate(180deg)' } : {}}
        >
          expand_more
        </span>
      </button>
      {open && (
        <div className="px-5 py-4 bg-surface-container text-sm text-on-surface-variant leading-relaxed border-t border-outline-variant/30">
          {faq.answer}
        </div>
      )}
    </div>
  )
}

type FormState = 'idle' | 'sending' | 'success' | 'error'

export function Help() {
  const [faqs, setFaqs] = useState<Faq[]>([])
  const [loadingFaqs, setLoadingFaqs] = useState(true)

  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [type, setType] = useState<'message' | 'report' | 'bug'>('message')
  const [formState, setFormState] = useState<FormState>('idle')
  const [errorMsg, setErrorMsg] = useState('')

  useEffect(() => {
    getFaqs()
      .then((res) => setFaqs(res.faqs))
      .catch(() => {})
      .finally(() => setLoadingFaqs(false))
  }, [])

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setFormState('sending')
    setErrorMsg('')

    try {
      await sendSupportMessage({ subject: subject.trim(), body: body.trim(), type })
      setFormState('success')
      setSubject('')
      setBody('')
      setType('message')
    } catch (err: unknown) {
      setFormState('error')
      setErrorMsg(err instanceof Error ? err.message : 'No se pudo enviar el mensaje.')
    }
  }

  return (
    <div className="max-w-2xl mx-auto px-4 py-8 space-y-10">

      {/* Header */}
      <div>
        <h1 className="font-headline font-bold text-2xl text-on-surface">Ayuda</h1>
        <p className="text-sm text-on-surface-variant mt-1">
          Encuentra respuestas rápidas o escríbenos directamente.
        </p>
      </div>

      {/* FAQs */}
      <section>
        <h2 className="font-headline font-semibold text-base text-on-surface mb-4 flex items-center gap-2">
          <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
            help
          </span>
          Preguntas frecuentes
        </h2>

        {loadingFaqs ? (
          <div className="space-y-3">
            {[1, 2, 3].map((i) => (
              <div key={i} className="h-14 rounded-2xl bg-surface-container animate-pulse" />
            ))}
          </div>
        ) : faqs.length === 0 ? (
          <p className="text-sm text-on-surface-variant">No hay preguntas frecuentes disponibles aún.</p>
        ) : (
          <div className="space-y-2">
            {faqs.map((faq) => (
              <FaqItem key={faq.id} faq={faq} />
            ))}
          </div>
        )}
      </section>

      {/* Contact form */}
      <section>
        <h2 className="font-headline font-semibold text-base text-on-surface mb-4 flex items-center gap-2">
          <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
            mail
          </span>
          Contacto
        </h2>

        {formState === 'success' ? (
          <div className="flex flex-col items-center gap-3 py-10 text-center bg-surface-container rounded-2xl border border-outline-variant/50">
            <span
              className="material-symbols-outlined text-5xl text-primary"
              style={{ fontVariationSettings: "'FILL' 1" }}
            >
              check_circle
            </span>
            <p className="font-semibold text-on-surface">Mensaje enviado</p>
            <p className="text-sm text-on-surface-variant max-w-xs">
              Te responderemos en tu correo electrónico lo antes posible.
            </p>
            <button
              type="button"
              onClick={() => setFormState('idle')}
              className="mt-2 text-sm font-semibold text-primary hover:underline"
            >
              Enviar otro mensaje
            </button>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-6 space-y-4">

            <div className="grid sm:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <label className="block text-sm font-semibold text-on-surface">Asunto</label>
                <input
                  type="text"
                  required
                  value={subject}
                  onChange={(e) => setSubject(e.target.value)}
                  placeholder="Describe brevemente tu consulta"
                  className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface placeholder-on-surface-variant/50 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                />
              </div>

              <div className="space-y-1.5">
                <label className="block text-sm font-semibold text-on-surface">Tipo</label>
                <select
                  value={type}
                  onChange={(e) => setType(e.target.value as 'message' | 'report' | 'bug')}
                  className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                >
                  <option value="message">Consulta general</option>
                  <option value="report">Sugerencia / Mejora</option>
                  <option value="bug">Reportar un error</option>
                </select>
              </div>
            </div>

            <div className="space-y-1.5">
              <label className="block text-sm font-semibold text-on-surface">Mensaje</label>
              <textarea
                required
                value={body}
                onChange={(e) => setBody(e.target.value)}
                rows={5}
                placeholder="Cuéntanos en qué podemos ayudarte..."
                className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-3 text-sm text-on-surface placeholder-on-surface-variant/50 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors resize-none"
              />
            </div>

            {formState === 'error' && (
              <p className="text-sm text-error font-medium">{errorMsg}</p>
            )}

            <div className="flex justify-end">
              <button
                type="submit"
                disabled={formState === 'sending'}
                className="flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-sm bg-primary text-on-primary hover:bg-primary/90 disabled:opacity-60 transition-all active:scale-95"
              >
                <span className="material-symbols-outlined text-base">send</span>
                {formState === 'sending' ? 'Enviando...' : 'Enviar mensaje'}
              </button>
            </div>

            <p className="text-xs text-on-surface-variant text-center">
              Te responderemos en el correo con el que te registraste.
            </p>
          </form>
        )}
      </section>

      {/* Historial de versiones */}
      <section>
        <h2 className="font-headline font-semibold text-base text-on-surface mb-4 flex items-center gap-2">
          <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
            history
          </span>
          Historial de versiones
        </h2>
        <div className="space-y-3">
          {(changelog as ChangelogEntry[]).map((entry) => (
            <div
              key={entry.version}
              className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl px-5 py-4 flex items-start gap-4 transition-all hover:border-outline-variant hover:shadow-sm"
            >
              <span className="shrink-0 mt-0.5 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-black bg-primary/10 text-primary tracking-wide">
                v{entry.version}
              </span>
              <div className="min-w-0">
                <p className="text-xs text-on-surface-variant mb-1">{entry.date}</p>
                <p className="text-sm text-on-surface leading-relaxed">{entry.description}</p>
              </div>
            </div>
          ))}
        </div>
      </section>

    </div>
  )
}
