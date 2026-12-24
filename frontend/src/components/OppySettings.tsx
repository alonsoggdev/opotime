import { useState } from 'react'
import {
  useCreateMcpToken, useDeleteAiSettings, useMcpConnections, useOppy, useRevokeMcpConnection, useSaveAiSettings,
} from '../hooks/useOppy'
import type { AiProvider } from '../services/oppy'
import { OppyAvatar } from './Oppy'

const PROVIDERS: { value: AiProvider; label: string; keyHelp: string; keyUrl: string }[] = [
  { value: 'anthropic', label: 'Claude (Anthropic)', keyHelp: 'Empieza por sk-ant-', keyUrl: 'https://console.anthropic.com/settings/keys' },
  { value: 'openai',    label: 'ChatGPT (OpenAI)',  keyHelp: 'Empieza por sk-',     keyUrl: 'https://platform.openai.com/api-keys' },
]

// wrap: muestra el texto completo en varias líneas (para frases de ejemplo)
function CopyField({ value, label, wrap = false }: { value: string; label?: string; wrap?: boolean }) {
  const [copied, setCopied] = useState(false)
  return (
    <div className="flex items-center gap-2">
      <code className={`flex-1 min-w-0 text-xs bg-surface-container px-3 py-2 rounded-lg text-on-surface ${wrap ? 'whitespace-normal break-words font-sans leading-snug' : 'truncate'}`} title={value}>{value}</code>
      <button
        type="button"
        onClick={() => { void navigator.clipboard?.writeText(value); setCopied(true); setTimeout(() => setCopied(false), 1500) }}
        className="shrink-0 text-xs font-semibold px-3 py-2 rounded-lg border border-outline-variant text-on-surface-variant hover:bg-surface-container"
        aria-label={label ?? 'Copiar'}
      >
        {copied ? 'Copiado' : 'Copiar'}
      </button>
    </div>
  )
}

// Sección de Ajustes: conectar el asistente de IA del usuario y, opcionalmente, su clave de API
export function OppySettings() {
  return (
    <section id="oppy" className="bg-surface-container-lowest rounded-2xl p-6 space-y-6 scroll-mt-24">
      <div className="flex items-center gap-3">
        <OppyAvatar size={44} />
        <div>
          <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide">Oppy e IA</h2>
          <p className="text-sm text-on-surface-variant">
            Oppy te dice en qué fallas tras cada test. Si conectas tu propia IA, además te explica los fallos y te propone qué repasar.
          </p>
        </div>
      </div>
      <McpSection />
      <AssistantUsesSection />
      <ApiKeySection />
    </section>
  )
}

function McpSection() {
  const { data } = useMcpConnections()
  const revoke = useRevokeMcpConnection()
  const createToken = useCreateMcpToken()
  const [tokenName, setTokenName] = useState('')
  const [newToken, setNewToken] = useState<string | null>(null)
  const [help, setHelp] = useState<'claude' | 'chatgpt' | 'other' | null>(null)
  const url = data?.url ?? ''

  return (
    <div className="space-y-3">
      <div>
        <h3 className="font-semibold text-on-surface">1. Conecta tu Claude o ChatGPT</h3>
        <p className="text-sm text-on-surface-variant">
          Usa tu propia suscripción: tu asistente podrá leer tus tests y fallos de OpoTime y dejarte recomendaciones que Oppy te enseñará aquí.
          Solo ve tus datos de estudio y puedes desconectarlo cuando quieras.
        </p>
      </div>

      {url && <CopyField value={url} label="Copiar URL del conector" />}

      <div className="flex flex-wrap gap-2">
        {([
          { key: 'claude' as const, label: 'Claude' },
          { key: 'chatgpt' as const, label: 'ChatGPT' },
          { key: 'other' as const, label: 'Otros (Claude Code, Cursor…)' },
        ]).map((h) => (
          <button
            key={h.key}
            type="button"
            onClick={() => setHelp(help === h.key ? null : h.key)}
            className={`text-xs font-semibold px-3 py-1.5 rounded-full border ${help === h.key ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant hover:bg-surface-container'}`}
          >
            {h.label}
          </button>
        ))}
      </div>

      {help === 'claude' && (
        <ol className="list-decimal pl-5 text-sm text-on-surface-variant space-y-1">
          <li>En claude.ai o en la app de escritorio, abre <b>Ajustes → Conectores</b>.</li>
          <li>Pulsa <b>Añadir conector personalizado</b>, llámalo «OpoTime» y pega la URL de arriba.</li>
          <li>Pulsa <b>Conectar</b>: volverás a OpoTime para aprobar el acceso.</li>
          <li>En un chat, activa el conector y pídele, por ejemplo: «Analiza mi último test de OpoTime».</li>
        </ol>
      )}
      {help === 'chatgpt' && (
        <ol className="list-decimal pl-5 text-sm text-on-surface-variant space-y-1">
          <li>En ChatGPT, abre <b>Ajustes → Aplicaciones y conectores → Avanzado</b> y activa el <b>modo desarrollador</b>.</li>
          <li>Crea un conector nuevo, pega la URL de arriba y elige autenticación <b>OAuth</b>.</li>
          <li>Al conectar, volverás a OpoTime para aprobar el acceso.</li>
          <li>Los planes y opciones disponibles dependen de tu cuenta de ChatGPT.</li>
        </ol>
      )}
      {help === 'other' && (
        <div className="text-sm text-on-surface-variant space-y-2">
          <p>Si tu cliente no admite OAuth, crea un token personal y envíalo en la cabecera <code>Authorization: Bearer …</code>.</p>
          <form
            onSubmit={(e) => {
              e.preventDefault()
              createToken.mutate(tokenName || 'Token personal', { onSuccess: (r) => { setNewToken(r.token); setTokenName('') } })
            }}
            className="flex gap-2"
          >
            <input
              value={tokenName}
              onChange={(e) => setTokenName(e.target.value)}
              placeholder="Nombre (p. ej. Claude Code)"
              maxLength={150}
              className="flex-1 min-w-0 bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40"
            />
            <button type="submit" disabled={createToken.isPending} className="px-3 py-2 rounded-xl bg-primary text-on-primary text-sm font-semibold disabled:opacity-50">
              Crear token
            </button>
          </form>
          {newToken && (
            <div className="space-y-2 rounded-xl border border-tertiary/40 bg-tertiary-fixed/20 p-3">
              <p className="text-xs font-semibold text-on-surface">Cópialo ahora: no se volverá a mostrar.</p>
              <CopyField value={newToken} label="Copiar token" />
              <p className="text-xs">Con Claude Code:</p>
              <CopyField value={`claude mcp add --transport http opotime ${url} --header "Authorization: Bearer ${newToken}"`} label="Copiar comando" />
            </div>
          )}
        </div>
      )}

      {data && data.connections.length > 0 && (
        <div className="divide-y divide-outline-variant/30 rounded-xl border border-outline-variant/40">
          {data.connections.map((c) => (
            <div key={c.id} className="flex items-center gap-3 px-3 py-2.5">
              <span className="material-symbols-outlined text-primary text-lg">{c.type === 'oauth' ? 'smart_toy' : 'key'}</span>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-semibold text-on-surface truncate">{c.name}</p>
                <p className="text-xs text-on-surface-variant">
                  {c.last_used_at ? `Último uso: ${new Date(c.last_used_at.replace(' ', 'T')).toLocaleDateString('es-ES')}` : 'Sin usar todavía'}
                </p>
              </div>
              <button
                type="button"
                onClick={() => { if (window.confirm(`¿Desconectar «${c.name}»?`)) revoke.mutate(c.id) }}
                className="text-xs font-semibold text-error hover:underline"
              >
                Desconectar
              </button>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

// Qué puede hacer el asistente conectado: importar preguntas de otra web, preparar tests y trabajar con los apuntes
function AssistantUsesSection() {
  const [client, setClient] = useState<'claude' | 'chatgpt'>('claude')

  return (
    <div className="space-y-3 pt-2 border-t border-outline-variant/30">
      <div className="pt-4">
        <h3 className="font-semibold text-on-surface">Qué puedes pedirle a tu asistente</h3>
        <p className="text-sm text-on-surface-variant">Con OpoTime conectado, tu Claude o ChatGPT puede añadir preguntas a tu banco, prepararte tests y trabajar con tus apuntes.</p>
      </div>

      <div className="space-y-2">
        <p className="text-sm font-semibold text-on-surface">Importar las preguntas de un test de otra web</p>
        <div className="flex gap-2">
          {([
            { key: 'claude' as const, label: 'Claude' },
            { key: 'chatgpt' as const, label: 'ChatGPT' },
          ]).map((c) => (
            <button
              key={c.key}
              type="button"
              onClick={() => setClient(c.key)}
              className={`text-xs font-semibold px-3 py-1.5 rounded-full border ${client === c.key ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant hover:bg-surface-container'}`}
            >
              {c.label}
            </button>
          ))}
        </div>
        {client === 'claude' ? (
          <>
            <ol className="list-decimal pl-5 text-sm text-on-surface-variant space-y-1">
              <li>Instala la extensión <b>Claude in Chrome</b> e inicia sesión con tu cuenta de Claude.</li>
              <li>Abre en Chrome la web del test (con tu sesión iniciada) y deja la pestaña abierta.</li>
              <li>En Claude, con el conector OpoTime activo, pídele algo como esto. Claude te pedirá permiso para usar el navegador.</li>
            </ol>
            <CopyField value="Abre la pestaña del test, pulsa «Corregir» y añade a OpoTime todas las preguntas con su respuesta correcta en el tema 5." label="Copiar ejemplo" wrap />
          </>
        ) : (
          <>
            <ol className="list-decimal pl-5 text-sm text-on-surface-variant space-y-1">
              <li>En ChatGPT, con el conector OpoTime activo, usa el <b>modo agente</b> (o el navegador de ChatGPT).</li>
              <li>El agente abre la web en su propio navegador, no ve tus pestañas: dale la dirección del test. Si la web pide iniciar sesión, te dejará hacerlo tú.</li>
              <li>Pídele algo como esto:</li>
            </ol>
            <CopyField value="Entra en <dirección del test>, pulsa «Corregir» y añade a OpoTime todas las preguntas con su respuesta correcta en el tema 5." label="Copiar ejemplo" wrap />
          </>
        )}
        <p className="text-xs text-on-surface-variant">
          Las preguntas que ya tengas en tu banco no se duplican. Si no dices el tema, te lo preguntará. Revisa después las preguntas en Tests → Preguntas.
        </p>
      </div>

      <div className="space-y-2">
        <p className="text-sm font-semibold text-on-surface">Prepararte un simulacro</p>
        <p className="text-sm text-on-surface-variant">
          Elige temas o bloques, número de preguntas y tiempo; si no dices el tiempo, usa el proporcional al examen real.
          El test te aparece en Tests y Oppy te avisa con un botón para empezarlo.
        </p>
        <CopyField value="Prepárame en OpoTime un test de 40 preguntas de los temas 3 y 5 y del bloque II, con 35 minutos." label="Copiar ejemplo" wrap />
      </div>

      <div className="space-y-2">
        <p className="text-sm font-semibold text-on-surface">Trabajar con tus apuntes</p>
        <p className="text-sm text-on-surface-variant">
          Puede leer los apuntes de cualquier tema (y sus anexos) para hacerte preguntas, resúmenes o esquemas, y también
          corregirlos o completarlos. Los cambios aparecen en Apuntes y lo que no toque se queda exactamente igual.
        </p>
        <CopyField value="Lee mis apuntes del tema 3 de OpoTime y genera 20 preguntas tipo test sobre ellos; añádelas a mi banco en ese tema." label="Copiar ejemplo" wrap />
        <CopyField value="Repasa mis apuntes del tema 5 de OpoTime, corrige los errores que veas y añade al final un esquema de la sección «Competencias»." label="Copiar ejemplo" wrap />
      </div>

      <div className="space-y-2">
        <p className="text-sm font-semibold text-on-surface">Reforzar tus apuntes con tus fallos</p>
        <p className="text-sm text-on-surface-variant">
          Lee las preguntas de «Mis fallos», busca dónde se explican en tus apuntes, mejora y destaca esa parte y retira las
          preguntas ya integradas. Si duda de alguna, la deja y te lo dice.
        </p>
        <CopyField value="Refuerza mis apuntes del tema 3 de OpoTime con las preguntas que he fallado." label="Copiar ejemplo" wrap />
        <p className="text-sm text-on-surface-variant">
          Cada aviso que añade queda enlazado a sus preguntas. Cuando las aciertes en todos los repasos (1, 3, 7 y 21 días),
          aparece como «Superado» y puedes quitarlo desde Apuntes o pedírselo.
        </p>
        <CopyField value="Explícame mis fallos del tema 3 de OpoTime con un truco para recordar cada respuesta y quita de los apuntes los que ya haya superado." label="Copiar ejemplo" wrap />
      </div>
    </div>
  )
}

function ApiKeySection() {
  const { data } = useOppy()
  const save = useSaveAiSettings()
  const remove = useDeleteAiSettings()
  const ai = data?.ai
  const [provider, setProvider] = useState<AiProvider | null>(null)
  const [model, setModel] = useState<string | null>(null)
  const [apiKey, setApiKey] = useState('')
  const [saved, setSaved] = useState(false)

  if (!ai) return null

  const currentProvider = provider ?? ai.provider ?? 'anthropic'
  const currentModel = model ?? (ai.provider === currentProvider ? ai.model : null) ?? ai.default_models[currentProvider]
  const info = PROVIDERS.find((p) => p.value === currentProvider)!
  const needsKey = !ai.configured || ai.provider !== currentProvider

  return (
    <div className="space-y-3 pt-2 border-t border-outline-variant/30">
      <div className="pt-4">
        <h3 className="font-semibold text-on-surface">2. Habla con Oppy dentro de la app <span className="text-xs font-normal text-on-surface-variant">(opcional)</span></h3>
        <p className="text-sm text-on-surface-variant">
          Para chatear con Oppy aquí necesitas una clave de API propia. Es distinta de la suscripción de Claude o ChatGPT:
          se paga aparte, por uso, en la cuenta del proveedor. Se guarda cifrada y nunca se muestra.
        </p>
      </div>

      {!ai.available ? (
        <p className="text-sm text-error">Esta opción no está disponible ahora mismo en el servidor.</p>
      ) : (
        <form
          onSubmit={(e) => {
            e.preventDefault()
            save.mutate(
              { provider: currentProvider, model: currentModel, ...(apiKey ? { api_key: apiKey } : {}) },
              { onSuccess: () => { setApiKey(''); setSaved(true); setTimeout(() => setSaved(false), 2000) } },
            )
          }}
          className="space-y-3"
        >
          <div className="grid grid-cols-2 gap-2">
            {PROVIDERS.map((p) => (
              <button
                key={p.value}
                type="button"
                onClick={() => { setProvider(p.value); setModel(null) }}
                className={`rounded-xl border px-3 py-2 text-sm font-semibold ${currentProvider === p.value ? 'border-primary bg-primary/5 text-primary' : 'border-outline-variant/60 text-on-surface hover:bg-surface-container-low'}`}
              >
                {p.label}
              </button>
            ))}
          </div>
          <label className="block space-y-1">
            <span className="text-sm font-semibold text-on-surface">Clave de API</span>
            <input
              type="password"
              autoComplete="off"
              value={apiKey}
              onChange={(e) => setApiKey(e.target.value)}
              placeholder={needsKey ? info.keyHelp : `Guardada (${ai.key_hint}). Déjalo vacío para mantenerla`}
              className="w-full bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40"
            />
            <a href={info.keyUrl} target="_blank" rel="noreferrer" className="text-xs text-primary hover:underline">Consigue una clave de {info.label}</a>
          </label>
          <label className="block space-y-1">
            <span className="text-sm font-semibold text-on-surface">Modelo</span>
            <input
              value={currentModel}
              onChange={(e) => setModel(e.target.value)}
              className="w-full bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40"
            />
          </label>
          {save.error && <p className="text-sm text-error">{save.error.message}</p>}
          <div className="flex items-center gap-3">
            <button
              type="submit"
              disabled={save.isPending || (needsKey && !apiKey)}
              className="px-4 py-2 rounded-xl bg-primary text-on-primary text-sm font-semibold disabled:opacity-50"
            >
              {save.isPending ? 'Guardando…' : 'Guardar'}
            </button>
            {saved && <span className="text-sm text-primary">Guardado</span>}
            {ai.configured && (
              <button
                type="button"
                onClick={() => { if (window.confirm('¿Borrar tu clave de API?')) remove.mutate() }}
                className="ml-auto text-xs font-semibold text-error hover:underline"
              >
                Borrar clave
              </button>
            )}
          </div>
        </form>
      )}
    </div>
  )
}
