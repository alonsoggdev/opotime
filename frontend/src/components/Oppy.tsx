import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import { useDeleteOppyNote, useMarkOppyNotesRead, useOppy, useTestInsights } from '../hooks/useOppy'
import { chatWithOppy } from '../services/oppy'
import type { ChatMessage, OppyNote } from '../services/oppy'
import { navigate } from '../router'
import { practiceTopics } from '../utils/practice'

// Oppy: la mascota de OpoTime que guía el estudio.
// - Sin IA: consejos a partir de los tests (en qué temas y preguntas fallas más).
// - Con el asistente de IA del usuario conectado por MCP: muestra los mensajes que le deja.
// - Con la clave de API propia del usuario: se puede hablar con él.

export type OppyMood = 'happy' | 'neutral' | 'worried'

// ─── Avatar ───────────────────────────────────────────────────────────────────

// Un búho con birrete, dibujado con los colores del tema
export function OppyAvatar({ size = 56, mood = 'happy', className = '' }: { size?: number; mood?: OppyMood; className?: string }) {
  const mouth = {
    happy: 'M27 41 Q32 46 37 41',
    neutral: 'M28 42 L36 42',
    worried: 'M27 44 Q32 39.5 37 44',
  }[mood]
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" className={`shrink-0 ${className}`} role="img" aria-label="Oppy">
      {/* cuerpo */}
      <ellipse cx="32" cy="38" rx="21" ry="22" className="fill-primary" />
      <ellipse cx="32" cy="44" rx="13" ry="13" className="fill-primary-fixed" />
      {/* alas */}
      <path d="M11 38 Q6 46 13 53 Q15 45 14 38 Z" className="fill-primary-container" />
      <path d="M53 38 Q58 46 51 53 Q49 45 50 38 Z" className="fill-primary-container" />
      {/* ojos */}
      <circle cx="24" cy="31" r="7.5" fill="#fff" />
      <circle cx="40" cy="31" r="7.5" fill="#fff" />
      <circle cx="25" cy="32" r="3.4" className="fill-on-primary-fixed" />
      <circle cx="39" cy="32" r="3.4" className="fill-on-primary-fixed" />
      <circle cx="26.2" cy="30.6" r="1.1" fill="#fff" />
      <circle cx="40.2" cy="30.6" r="1.1" fill="#fff" />
      {mood === 'worried' && (
        <>
          <path d="M18 22 L28 24.5" strokeWidth="2" strokeLinecap="round" className="stroke-on-primary" />
          <path d="M46 22 L36 24.5" strokeWidth="2" strokeLinecap="round" className="stroke-on-primary" />
        </>
      )}
      {/* pico y boca */}
      <path d="M30 36 L34 36 L32 39 Z" className="fill-tertiary-fixed-dim" />
      <path d={mouth} fill="none" strokeWidth="1.8" strokeLinecap="round" className="stroke-on-primary-fixed" />
      {/* birrete */}
      <path d="M14 15 L32 8 L50 15 L32 22 Z" className="fill-on-surface" />
      <rect x="25" y="16" width="14" height="5" rx="1" className="fill-on-surface" />
      <path d="M47 16 L47 24" strokeWidth="1.5" className="stroke-tertiary-fixed-dim" />
      <circle cx="47" cy="25" r="1.8" className="fill-tertiary-fixed-dim" />
    </svg>
  )
}

// Oppy con un bocadillo
export function OppySays({ mood = 'happy', title, children, className = '' }: { mood?: OppyMood; title?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <div className={`flex items-start gap-3 ${className}`}>
      <OppyAvatar mood={mood} />
      <div className="relative flex-1 min-w-0 bg-surface-container-lowest border border-primary/20 rounded-2xl rounded-tl-sm px-4 py-3 space-y-1.5">
        {title && <p className="text-sm font-bold text-on-surface">{title}</p>}
        {children}
      </div>
    </div>
  )
}

function topicLabel(t: { topic_number: number | null; title: string | null }) {
  return t.topic_number !== null ? `T${t.topic_number} · ${t.title ?? ''}` : (t.title ?? 'Tema')
}

// ─── Tras un test ─────────────────────────────────────────────────────────────

export function OppyTestCard({ testId }: { testId: number }) {
  const { data, isLoading } = useTestInsights(testId)
  const { data: oppy } = useOppy()
  const [chatOpen, setChatOpen] = useState(false)

  if (isLoading) {
    return (
      <OppySays mood="neutral">
        <p className="text-sm text-on-surface-variant">Estoy mirando tus respuestas…</p>
      </OppySays>
    )
  }
  if (!data) return null

  const score = data.tips.length > 0 && data.topics.some((t) => t.failed > 0)
  const mood: OppyMood = data.headline.startsWith('¡Muy') ? 'happy' : data.headline.startsWith('Aprobado') ? 'neutral' : 'worried'
  const failing = data.topics.filter((t) => t.failed > 0).slice(0, 5)

  return (
    <div className="bg-primary/5 rounded-2xl p-4 sm:p-5 space-y-4">
      <OppySays mood={mood} title={data.headline}>
        {data.tips.length > 0 && (
          <ul className="space-y-1">
            {data.tips.map((tip, i) => <li key={i} className="text-sm text-on-surface-variant leading-snug">{tip}</li>)}
          </ul>
        )}
      </OppySays>

      {score && failing.length > 0 && (
        <div className="bg-surface-container-lowest rounded-xl p-4 space-y-2.5">
          <p className="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Dónde has fallado</p>
          {failing.map((t) => (
            <div key={t.topic_id ?? 'none'} className="space-y-1">
              <div className="flex items-center gap-2 text-sm">
                <span className="flex-1 truncate text-on-surface">{t.topic_id ? topicLabel(t) : 'Sin tema'}</span>
                <span className="text-xs text-error font-semibold shrink-0">{t.failed} de {t.total}</span>
              </div>
              <div className="h-1.5 rounded-full bg-surface-container-high overflow-hidden">
                <div className="h-full bg-error/70 rounded-full" style={{ width: `${Math.round((t.failed / t.total) * 100)}%` }} />
              </div>
            </div>
          ))}
        </div>
      )}

      {data.repeated_failures.length > 0 && (
        <div className="bg-surface-container-lowest rounded-xl p-4 space-y-2">
          <p className="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Se te resisten</p>
          {data.repeated_failures.slice(0, 3).map((q) => (
            <div key={q.question_id} className="text-sm">
              <p className="text-on-surface line-clamp-2">{q.statement}</p>
              <p className="text-xs text-on-surface-variant">
                Fallada {q.times_failed_before + 1} {q.times_failed_before + 1 === 1 ? 'vez' : 'veces'}
                {q.topic_id ? ` · ${topicLabel({ topic_number: q.topic_number, title: q.topic_title })}` : ''}
              </p>
            </div>
          ))}
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {data.suggested_topic_ids.length > 0 && (
          <button
            type="button"
            onClick={() => practiceTopics(data.suggested_topic_ids)}
            className="signature-gradient text-on-primary font-bold px-4 py-2 rounded-xl text-sm flex items-center gap-1.5 transition-all hover:scale-[1.02] active:scale-[0.98]"
          >
            <span className="material-symbols-outlined text-base">replay</span>
            Test de repaso de {data.suggested_topic_ids.length === 1 ? 'ese tema' : 'esos temas'}
          </button>
        )}
        {oppy?.ai.configured ? (
          <button
            type="button"
            onClick={() => setChatOpen(!chatOpen)}
            className="px-4 py-2 rounded-xl text-sm font-semibold border border-primary/40 text-primary hover:bg-primary/10 flex items-center gap-1.5"
          >
            <span className="material-symbols-outlined text-base">chat</span>
            {chatOpen ? 'Cerrar chat' : 'Pregúntale a Oppy'}
          </button>
        ) : (
          <button type="button" onClick={() => navigate('/settings#oppy')} className="text-xs text-primary hover:underline underline-offset-4 self-center">
            Conecta tu IA para que Oppy te explique los fallos
          </button>
        )}
      </div>

      {chatOpen && <OppyChat testId={testId} />}
    </div>
  )
}

// ─── En el panel de hoy ───────────────────────────────────────────────────────

export function OppyDashboardCard() {
  const { data, isLoading } = useOppy()
  const markRead = useMarkOppyNotesRead()
  const deleteNote = useDeleteOppyNote()
  const [chatOpen, setChatOpen] = useState(false)

  if (isLoading || !data) return null

  const { overview, notes, ai } = data
  // Solo se señalan como flojos los temas por debajo del 70 % de aciertos
  const weak = overview.weak_topics.filter((t) => t.accuracy < 70)
  const unread = notes.filter((n) => !n.read_at)
  const shown = (unread.length > 0 ? unread : notes).slice(0, 3)
  const mood: OppyMood = overview.tests_completed === 0 ? 'neutral'
    : (weak[0]?.accuracy ?? 100) < 50 ? 'worried' : 'happy'

  return (
    <section className="mb-8 bg-primary/5 rounded-2xl p-4 sm:p-5 space-y-4">
      <OppySays mood={mood} title="Hola, soy Oppy">
        <ul className="space-y-1">
          {overview.tips.map((tip, i) => <li key={i} className="text-sm text-on-surface-variant leading-snug">{tip}</li>)}
        </ul>
        {weak.length > 0 && (
          <div className="flex flex-wrap gap-1.5 pt-1">
            {weak.slice(0, 3).map((t) => (
              <span key={t.topic_id} className="text-xs px-2 py-0.5 rounded-full bg-error/10 text-error font-semibold">
                {topicLabel(t)} · {t.accuracy}%
              </span>
            ))}
          </div>
        )}
      </OppySays>

      {shown.length > 0 && (
        <div className="space-y-2">
          {shown.map((n) => (
            <NoteCard key={n.id} note={n} onDismiss={() => deleteNote.mutate(n.id)} />
          ))}
          {unread.length > 0 && (
            <button type="button" onClick={() => markRead.mutate(undefined)} className="text-xs text-on-surface-variant hover:text-on-surface">
              Marcar como leídos
            </button>
          )}
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {weak.length > 0 && (
          <button
            type="button"
            onClick={() => practiceTopics(weak.slice(0, 3).map((t) => t.topic_id))}
            className="px-4 py-2 rounded-xl text-sm font-semibold bg-primary text-on-primary flex items-center gap-1.5 hover:opacity-90"
          >
            <span className="material-symbols-outlined text-base">replay</span>
            Repasar mis temas flojos
          </button>
        )}
        {ai.configured && (
          <button
            type="button"
            onClick={() => setChatOpen(!chatOpen)}
            className="px-4 py-2 rounded-xl text-sm font-semibold border border-primary/40 text-primary hover:bg-primary/10 flex items-center gap-1.5"
          >
            <span className="material-symbols-outlined text-base">chat</span>
            {chatOpen ? 'Cerrar chat' : 'Hablar con Oppy'}
          </button>
        )}
        {!ai.configured && data.mcp.connections === 0 && (
          <button type="button" onClick={() => navigate('/settings#oppy')} className="text-xs text-primary hover:underline underline-offset-4 self-center">
            Conecta tu Claude o ChatGPT a Oppy
          </button>
        )}
      </div>

      {chatOpen && <OppyChat />}
    </section>
  )
}

function NoteCard({ note, onDismiss }: { note: OppyNote; onDismiss: () => void }) {
  return (
    <div className={`bg-surface-container-lowest rounded-xl p-3.5 space-y-1.5 border ${note.read_at ? 'border-transparent' : 'border-primary/30'}`}>
      <div className="flex items-start gap-2">
        <span className="material-symbols-outlined text-primary text-lg shrink-0">smart_toy</span>
        <div className="flex-1 min-w-0">
          {note.title && <p className="text-sm font-semibold text-on-surface">{note.title}</p>}
          <p className="text-sm text-on-surface-variant whitespace-pre-wrap">{note.body}</p>
          <p className="text-[11px] text-outline mt-1">De {note.author} · {new Date(note.created_at.replace(' ', 'T')).toLocaleDateString('es-ES', { day: 'numeric', month: 'short' })}</p>
        </div>
        <button type="button" onClick={onDismiss} title="Quitar" className="text-outline hover:text-on-surface shrink-0">
          <span className="material-symbols-outlined text-base">close</span>
        </button>
      </div>
      {note.topic_ids.length > 0 && (
        <button type="button" onClick={() => practiceTopics(note.topic_ids)} className="text-xs font-semibold text-primary hover:underline underline-offset-4">
          Hacer un test de {note.topic_ids.length === 1 ? 'ese tema' : `esos ${note.topic_ids.length} temas`}
        </button>
      )}
    </div>
  )
}

// ─── Chat (con la clave de API del usuario) ───────────────────────────────────

export function OppyChat({ testId }: { testId?: number }) {
  const [messages, setMessages] = useState<ChatMessage[]>([])
  const [draft, setDraft] = useState('')
  const [sending, setSending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const endRef = useRef<HTMLDivElement>(null)

  useEffect(() => { endRef.current?.scrollIntoView({ block: 'nearest' }) }, [messages, sending])

  const suggestions = testId
    ? ['¿Por qué he fallado estas preguntas?', '¿Qué repaso antes del próximo test?']
    : ['¿En qué fallo más?', 'Hazme un plan para esta semana']

  async function send(text: string) {
    const content = text.trim()
    if (!content || sending) return
    const next: ChatMessage[] = [...messages, { role: 'user', content }]
    setMessages(next)
    setDraft('')
    setSending(true)
    setError(null)
    try {
      const { reply } = await chatWithOppy(next, testId)
      setMessages([...next, { role: 'assistant', content: reply }])
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se ha podido hablar con Oppy')
      // Se quita el mensaje para poder reenviarlo
      setMessages(messages)
      setDraft(content)
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="bg-surface-container-lowest rounded-xl p-3 space-y-3">
      <div className="max-h-80 overflow-y-auto space-y-2.5 pr-1">
        {messages.length === 0 && (
          <div className="flex flex-wrap gap-1.5">
            {suggestions.map((s) => (
              <button key={s} type="button" onClick={() => send(s)} className="text-xs px-2.5 py-1 rounded-full border border-outline-variant text-on-surface-variant hover:bg-surface-container">
                {s}
              </button>
            ))}
          </div>
        )}
        {messages.map((m, i) => (
          <div key={i} className={`flex ${m.role === 'user' ? 'justify-end' : 'justify-start gap-2'}`}>
            {m.role === 'assistant' && <OppyAvatar size={28} />}
            <p className={`text-sm whitespace-pre-wrap rounded-2xl px-3 py-2 max-w-[85%] ${
              m.role === 'user' ? 'bg-primary text-on-primary rounded-br-sm' : 'bg-surface-container text-on-surface rounded-bl-sm'
            }`}>
              {m.content}
            </p>
          </div>
        ))}
        {sending && (
          <div className="flex gap-2 items-center">
            <OppyAvatar size={28} mood="neutral" />
            <span className="text-xs text-on-surface-variant">Oppy está pensando…</span>
          </div>
        )}
        <div ref={endRef} />
      </div>
      {error && <p className="text-xs text-error">{error}</p>}
      <form onSubmit={(e) => { e.preventDefault(); void send(draft) }} className="flex gap-2">
        <input
          value={draft}
          onChange={(e) => setDraft(e.target.value)}
          placeholder="Pregúntale a Oppy…"
          maxLength={4000}
          className="flex-1 min-w-0 bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40"
        />
        <button type="submit" disabled={!draft.trim() || sending} className="px-3 rounded-xl bg-primary text-on-primary disabled:opacity-40">
          <span className="material-symbols-outlined text-base">send</span>
        </button>
      </form>
    </div>
  )
}
