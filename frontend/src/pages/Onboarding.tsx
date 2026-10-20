import { useState, useEffect, useRef } from 'react'
import { useAuth } from '../context/AuthContext'
import { navigate } from '../router'
import {
  fetchOposiciones,
  searchOposiciones,
  createOposicion,
  fetchSuggestedTopics,
  saveUserOposicion,
} from '../services/oposiciones'
import { createTopicsBatch } from '../services/topics'
import { parseTopicList } from '../utils/parseTopicList'
import { BlockSelect } from '../components/BlockSelect'
import { buildDemoTopics } from '../data/demoTopics'
import type { Oposicion } from '../types'
import type { SuggestedTopic } from '../services/oposiciones'

// ─── Types ────────────────────────────────────────────────────────────────────

interface EditableTopic {
  localId: string
  title: string
  category_id: number | null
  category_name: string
}

type Step = 'pick' | 'topics'

function buildPlaceholderTopics(count: number): EditableTopic[] {
  return Array.from({ length: count }, (_, i) => ({
    localId: uid(),
    title: `Tema ${i + 1}`,
    category_id: null,
    category_name: '',
  }))
}

function uid() {
  return Math.random().toString(36).slice(2)
}

// ─── Step 1: pick oposición ───────────────────────────────────────────────────

function OposicionPicker({
  onSelect,
}: {
  onSelect: (oposicion: Oposicion) => void
}) {
  const [all, setAll] = useState<Oposicion[]>([])
  const [filter, setFilter] = useState('')
  const [selected, setSelected] = useState<Oposicion | null>(null)
  const [showAddNew, setShowAddNew] = useState(false)
  const [newName, setNewName] = useState('')
  const [similar, setSimilar] = useState<Oposicion[]>([])
  const [searching, setSearching] = useState(false)
  const [loadingList, setLoadingList] = useState(true)
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(() => {
    fetchOposiciones()
      .then(setAll)
      .finally(() => setLoadingList(false))
  }, [])

  const filtered = filter.trim()
    ? all.filter((o) =>
        o.name.toLowerCase().includes(filter.toLowerCase()),
      )
    : all

  function handleNewNameChange(value: string) {
    setNewName(value)
    setSimilar([])

    if (debounceRef.current) clearTimeout(debounceRef.current)

    if (value.trim().length < 2) return

    debounceRef.current = setTimeout(async () => {
      setSearching(true)
      try {
        const results = await searchOposiciones(value)
        setSimilar(results)
      } finally {
        setSearching(false)
      }
    }, 350)
  }

  function pickExisting(oposicion: Oposicion) {
    setSelected(oposicion)
    setShowAddNew(false)
    setNewName('')
    setSimilar([])
  }

  function clearSelection() {
    setSelected(null)
  }

  function handleContinue() {
    if (selected) onSelect(selected)
  }

  return (
    <div className="space-y-6">
      {selected ? (
        <div className="flex items-center gap-3 rounded-xl border border-primary/30 bg-primary/5 px-4 py-3">
          <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>
            school
          </span>
          <span className="flex-1 font-semibold text-on-surface">{selected.name}</span>
          <button
            type="button"
            onClick={clearSelection}
            className="text-outline hover:text-error transition-colors"
          >
            <span className="material-symbols-outlined text-xl">close</span>
          </button>
        </div>
      ) : (
        <>
          {/* Filtro + lista */}
          <div className="space-y-2">
            <div className="relative">
              <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-lg pointer-events-none">
                search
              </span>
              <input
                type="text"
                placeholder="Buscar oposición..."
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
                className="w-full pl-9 pr-4 py-2.5 rounded-xl border border-surface-container-highest bg-surface-container-low text-on-surface placeholder:text-outline-variant text-sm focus:outline-none focus:border-primary transition-colors"
              />
            </div>

            <div className="max-h-52 overflow-y-auto rounded-xl border border-surface-container-highest divide-y divide-surface-container-highest">
              {loadingList ? (
                <div className="py-6 text-center text-sm text-outline">Cargando...</div>
              ) : filtered.length === 0 ? (
                <div className="py-6 text-center text-sm text-outline">
                  {all.length === 0 ? 'Aún no hay oposiciones. ¡Sé el primero!' : 'Sin resultados'}
                </div>
              ) : (
                filtered.map((o) => (
                  <button
                    key={o.id}
                    type="button"
                    onClick={() => pickExisting(o)}
                    className="w-full text-left px-4 py-3 hover:bg-surface-container-low transition-colors text-sm"
                  >
                    <span className="font-medium text-on-surface">{o.name}</span>
                    {o.user_count > 0 && (
                      <span className="ml-2 text-xs text-outline">
                        {o.user_count} {o.user_count === 1 ? 'usuario' : 'usuarios'}
                      </span>
                    )}
                  </button>
                ))
              )}
            </div>
          </div>

          {/* Añadir nueva */}
          {!showAddNew ? (
            <button
              type="button"
              onClick={() => setShowAddNew(true)}
              className="text-sm text-primary hover:underline underline-offset-4 font-medium"
            >
              ¿No encuentras la tuya? Añádela aquí
            </button>
          ) : (
            <div className="rounded-xl border border-surface-container-highest bg-surface-container-low p-4 space-y-3">
              <p className="text-sm font-semibold text-on-surface-variant">Añadir nueva oposición</p>
              <input
                type="text"
                autoFocus
                placeholder="Ej: Policía Nacional Escala Básica"
                value={newName}
                onChange={(e) => handleNewNameChange(e.target.value)}
                className="w-full px-0 py-2.5 bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary text-on-surface placeholder:text-outline-variant text-sm outline-none transition-colors"
              />

              {/* Sugerencias similares */}
              {(similar.length > 0 || searching) && (
                <div className="space-y-1">
                  <p className="text-xs text-outline-variant font-medium">
                    {searching ? 'Buscando similares...' : 'Oposiciones similares — ¿es alguna de estas?'}
                  </p>
                  {!searching && similar.map((o) => (
                    <button
                      key={o.id}
                      type="button"
                      onClick={() => pickExisting(o)}
                      className="block w-full text-left px-3 py-2 rounded-lg bg-surface-container hover:bg-surface-container-high transition-colors text-sm text-on-surface"
                    >
                      {o.name}
                    </button>
                  ))}
                </div>
              )}

              <div className="flex gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => { setShowAddNew(false); setNewName(''); setSimilar([]) }}
                  className="text-sm text-outline hover:text-on-surface transition-colors"
                >
                  Cancelar
                </button>
                {newName.trim().length >= 2 && (
                  <button
                    type="button"
                    onClick={() => {
                      const fakeOposicion = { id: -1, name: newName.trim(), user_count: 0, created_at: '', updated_at: '' }
                      setSelected(fakeOposicion)
                      setShowAddNew(false)
                    }}
                    className="ml-auto text-sm font-semibold text-primary hover:underline underline-offset-4"
                  >
                    Crear «{newName.trim()}»
                  </button>
                )}
              </div>
            </div>
          )}
        </>
      )}

      <button
        type="button"
        disabled={!selected}
        onClick={handleContinue}
        className="signature-gradient w-full text-on-primary font-bold py-4 rounded-xl shadow-lg shadow-primary/20 hover:scale-[1.02] active:scale-[0.98] transition-all duration-200 disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none"
      >
        Continuar
      </button>
    </div>
  )
}

// ─── Step 2: editar temas sugeridos ──────────────────────────────────────────

function TopicsEditor({
  suggested,
  onConfirm,
  onSkip,
  saving,
  isAdmin,
}: {
  suggested: SuggestedTopic[]
  onConfirm: (topics: EditableTopic[]) => void
  onSkip: () => void
  saving: boolean
  isAdmin: boolean
}) {
  const [mode, setMode] = useState<'edit' | 'paste' | 'quick'>(suggested.length > 0 ? 'edit' : 'quick')
  const [topics, setTopics] = useState<EditableTopic[]>(() =>
    suggested.map((t) => ({ localId: uid(), title: t.title, category_id: t.category_id ?? null, category_name: t.category ?? '' })),
  )

  // ── Paste mode state ──────────────────────────────────────────────────────
  const [pasteText, setPasteText] = useState('')
  const [parsed, setParsed] = useState<{ title: string; topic_number: number }[] | null>(null)
  const [parseError, setParseError] = useState<string | null>(null)

  // ── Quick mode state ──────────────────────────────────────────────────────
  const [quickCount, setQuickCount] = useState('')

  function handleQuickConfirm() {
    const n = parseInt(quickCount, 10)
    if (isNaN(n) || n < 1) return
    onConfirm(buildPlaceholderTopics(n))
  }

  function handleAnalyze() {
    const result = parseTopicList(pasteText)
    if (result.ok) {
      setParsed(result.topics)
      setParseError(null)
    } else {
      setParsed(null)
      setParseError(result.error)
    }
  }

  function handleImportParsed() {
    if (!parsed) return
    setTopics(parsed.map((t) => ({ localId: uid(), title: t.title, category_id: null, category_name: '' })))
    setParsed(null)
    setPasteText('')
    setParseError(null)
    setMode('edit')
  }

  // ── Edit mode state ───────────────────────────────────────────────────────
  function updateTitle(localId: string, value: string) {
    setTopics((prev) => prev.map((t) => (t.localId === localId ? { ...t, title: value } : t)))
  }

  function updateBlock(localId: string, id: number | null, name: string | null) {
    setTopics((prev) => prev.map((t) => (t.localId === localId ? { ...t, category_id: id, category_name: name ?? '' } : t)))
  }

  function remove(localId: string) {
    setTopics((prev) => prev.filter((t) => t.localId !== localId))
  }

  function addBlank() {
    setTopics((prev) => [...prev, { localId: uid(), title: '', category_id: null, category_name: '' }])
  }

  const valid = topics.filter((t) => t.title.trim() !== '')

  return (
    <div className="space-y-4">
      {/* Tabs */}
      <div className="flex rounded-xl overflow-hidden border border-surface-container-highest">
        {([
          { key: 'quick' as const, label: 'Solo cantidad', icon: 'bolt' },
          { key: 'edit' as const, label: 'Editar', icon: 'edit' },
          { key: 'paste' as const, label: 'Pegar listado', icon: 'content_paste' },
        ]).map((tab) => (
          <button
            key={tab.key}
            type="button"
            onClick={() => setMode(tab.key)}
            className={`flex-1 flex items-center justify-center gap-1.5 py-2.5 text-sm font-semibold transition-all ${
              mode === tab.key
                ? 'bg-primary/10 text-primary border-b-2 border-primary'
                : 'text-on-surface-variant hover:bg-surface-container-low'
            }`}
          >
            <span className="material-symbols-outlined text-base">{tab.icon}</span>
            {tab.label}
          </button>
        ))}
      </div>

      {/* ── Quick mode ─────────────────────────────────────────────────── */}
      {mode === 'quick' && (
        <div className="space-y-3">
          <p className="text-sm text-on-surface-variant leading-relaxed">
            Dinos solo cuántos temas tiene tu temario y empieza a estudiar ya. Podrás renombrarlos
            luego, uno a uno, desde la pantalla de Temas.
          </p>

          <input
            type="number"
            min={1}
            autoFocus
            placeholder="Nº de temas, ej: 30"
            value={quickCount}
            onChange={(e) => setQuickCount(e.target.value)}
            className="w-full px-4 py-3 rounded-xl border border-surface-container-highest bg-surface-container-low text-on-surface placeholder:text-outline-variant text-sm focus:outline-none focus:border-primary transition-colors"
          />

          <button
            type="button"
            disabled={saving || !quickCount.trim() || parseInt(quickCount, 10) < 1}
            onClick={handleQuickConfirm}
            className="signature-gradient w-full py-3 rounded-xl text-on-primary font-bold text-sm transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none"
          >
            {saving ? 'Guardando...' : 'Empezar a estudiar'}
          </button>
        </div>
      )}

      {/* ── Paste mode ─────────────────────────────────────────────────── */}
      {mode === 'paste' && (
        <div className="space-y-3">
          <p className="text-sm text-on-surface-variant leading-relaxed">
            Pega el temario de tu oposición. Usa numeración{' '}
            <code className="bg-surface-container px-1 rounded text-primary font-mono">1. 2. 3.</code>
            {' '}o viñetas{' '}
            <code className="bg-surface-container px-1 rounded text-primary font-mono">- • *</code>
            {' '}para separar los temas.
          </p>

          <textarea
            value={pasteText}
            onChange={(e) => { setPasteText(e.target.value); setParsed(null); setParseError(null) }}
            rows={7}
            placeholder={`Ejemplo:\n1. Derecho Constitucional\n2. Derechos fundamentales\n3. El Gobierno y la Administración`}
            className="w-full bg-surface-container-low border border-surface-container-highest rounded-xl px-4 py-3 text-sm text-on-surface placeholder:text-outline-variant resize-none outline-none focus:border-primary transition-colors"
          />

          <button
            type="button"
            onClick={handleAnalyze}
            disabled={!pasteText.trim()}
            className="w-full py-2.5 rounded-xl font-bold border-2 border-outline-variant text-on-surface hover:bg-surface-container-high transition-all active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed text-sm"
          >
            Analizar lista
          </button>

          {parseError && (
            <div className="flex items-start gap-3 rounded-xl border border-error/20 bg-error-container px-4 py-3">
              <span className="material-symbols-outlined text-on-error-container text-xl shrink-0 mt-0.5">warning</span>
              <p className="text-sm text-on-error-container">{parseError}</p>
            </div>
          )}

          {parsed && (
            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <p className="text-sm font-semibold text-on-surface">{parsed.length} temas detectados</p>
                <span className="text-xs text-on-surface-variant">Revisa antes de importar</span>
              </div>
              <ul className="max-h-40 overflow-y-auto rounded-xl border border-outline-variant divide-y divide-outline-variant/50">
                {parsed.map((t, i) => (
                  <li key={i} className="flex items-center gap-3 px-4 py-2 bg-surface-container-lowest">
                    <span className="text-xs font-bold text-primary w-6 shrink-0">{t.topic_number}</span>
                    <span className="text-sm text-on-surface truncate">{t.title}</span>
                  </li>
                ))}
              </ul>
              <button
                type="button"
                onClick={handleImportParsed}
                className="signature-gradient w-full py-2.5 rounded-xl text-on-primary font-bold text-sm transition-all hover:scale-[1.02] active:scale-[0.98]"
              >
                Usar estos {parsed.length} temas
              </button>
            </div>
          )}
        </div>
      )}

      {/* ── Edit mode ──────────────────────────────────────────────────── */}
      {mode === 'edit' && (
        <>
          {topics.length === 0 ? (
            <p className="text-sm text-on-surface-variant text-center py-4">
              Aún no hay temas. Añade uno o pega un listado.
            </p>
          ) : (
            <div className="space-y-2 max-h-72 overflow-y-auto pr-1">
              {topics.map((topic, idx) => (
                <div key={topic.localId} className="flex items-start gap-2 group">
                  <span className="mt-2.5 text-xs font-bold text-outline-variant w-6 text-right shrink-0">
                    {idx + 1}
                  </span>
                  <div className="flex-1 flex flex-col gap-1">
                    <input
                      type="text"
                      placeholder="Título del tema"
                      value={topic.title}
                      onChange={(e) => updateTitle(topic.localId, e.target.value)}
                      className="w-full px-3 py-2 rounded-lg border border-surface-container-highest bg-surface-container-low focus:border-primary focus:outline-none text-sm text-on-surface placeholder:text-outline-variant transition-colors"
                    />
                    <BlockSelect
                      value={topic.category_id}
                      onChange={(id, name) => updateBlock(topic.localId, id, name)}
                      placeholder="Bloque (opcional)"
                      size="sm"
                    />
                  </div>
                  <button
                    type="button"
                    onClick={() => remove(topic.localId)}
                    className="mt-2 text-outline hover:text-error transition-colors opacity-0 group-hover:opacity-100"
                  >
                    <span className="material-symbols-outlined text-lg">delete</span>
                  </button>
                </div>
              ))}
            </div>
          )}

          <button
            type="button"
            onClick={addBlank}
            className="flex items-center gap-1.5 text-sm text-primary hover:underline underline-offset-4 font-medium"
          >
            <span className="material-symbols-outlined text-base">add</span>
            Añadir tema
          </button>
        </>
      )}

      {/* Botón de generación rápida — solo admin */}
      {isAdmin && mode !== 'quick' && (
        <div className="flex items-center gap-3 px-4 py-3 rounded-xl bg-secondary-container/40 border border-secondary/20">
          <span className="material-symbols-outlined text-secondary text-xl shrink-0">auto_fix_high</span>
          <div className="flex-1 min-w-0">
            <p className="text-xs font-bold text-secondary uppercase tracking-wider">Admin</p>
            <p className="text-xs text-on-surface-variant">Genera los 74 temas del temario con bloques aleatorios</p>
          </div>
          <button
            type="button"
            disabled={saving}
            onClick={() => {
              const demo = buildDemoTopics()
              setTopics(demo.map((t) => ({ localId: uid(), title: t.title, category_id: null, category_name: t.category })))
              setMode('edit')
            }}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-secondary-container text-on-secondary-container hover:bg-secondary/20 active:scale-[0.97] transition-all disabled:opacity-50 shrink-0"
          >
            <span className="material-symbols-outlined text-sm">bolt</span>
            Generar
          </button>
        </div>
      )}

      {/* ── Actions ────────────────────────────────────────────────────── */}
      {mode !== 'quick' && (
        <div className="flex gap-3 pt-1">
          <button
            type="button"
            onClick={onSkip}
            disabled={saving}
            className="flex-1 py-3 rounded-xl border border-surface-container-highest text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low transition-colors disabled:opacity-50"
          >
            Empezar sin temas
          </button>
          <button
            type="button"
            disabled={saving || valid.length === 0}
            onClick={() => onConfirm(valid)}
            className="flex-1 signature-gradient text-on-primary font-bold py-3 rounded-xl shadow-lg shadow-primary/20 hover:scale-[1.02] active:scale-[0.98] transition-all duration-200 disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none text-sm"
          >
            {saving ? 'Guardando...' : `Confirmar ${valid.length} ${valid.length === 1 ? 'tema' : 'temas'}`}
          </button>
        </div>
      )}
    </div>
  )
}

// ─── Main page ────────────────────────────────────────────────────────────────

export function Onboarding() {
  const { refreshSession, user } = useAuth()
  const isAdmin = user?.role_name === 'admin'
  const [step, setStep] = useState<Step>('pick')
  const [chosenOposicion, setChosenOposicion] = useState<Oposicion | null>(null)
  const [suggested, setSuggested] = useState<SuggestedTopic[]>([])
  const [loadingTopics, setLoadingTopics] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')

  async function handleOposicionSelected(oposicion: Oposicion) {
    setError('')
    setLoadingTopics(true)

    try {
      let resolved = oposicion

      // New oposición (id = -1 means it hasn't been persisted yet)
      if (oposicion.id === -1) {
        resolved = await createOposicion(oposicion.name)
      }

      setChosenOposicion(resolved)

      const topics = await fetchSuggestedTopics(resolved.id)
      setSuggested(topics)
      setStep('topics')
    } catch {
      setError('Ocurrió un error. Inténtalo de nuevo.')
    } finally {
      setLoadingTopics(false)
    }
  }

  async function finish(topicsToCreate: EditableTopic[]) {
    if (!chosenOposicion) return
    setSaving(true)
    setError('')

    try {
      await saveUserOposicion(chosenOposicion.id)

      if (topicsToCreate.length > 0) {
        await createTopicsBatch({
          topics: topicsToCreate.map((t, i) => ({
            title: t.title,
            topic_number: i + 1,
            category_id: t.category_id ?? undefined,
            // si no hay category_id pero sí nombre (p.ej. generados por admin), el backend crea el bloque
            category: !t.category_id && t.category_name ? t.category_name : undefined,
          })),
        })
      }

      await refreshSession()
      navigate('/dashboard')
    } catch {
      setError('No se pudo guardar. Inténtalo de nuevo.')
      setSaving(false)
    }
  }

  return (
    <div className="bg-surface text-on-surface min-h-screen flex flex-col">
      <main className="flex-grow flex items-center justify-center px-6 py-12 md:py-24">
        <div className="max-w-6xl w-full grid grid-cols-1 md:grid-cols-12 overflow-hidden rounded-xl editorial-shadow">

          {/* Panel de marca */}
          <div className="hidden md:flex md:col-span-5 signature-gradient flex-col justify-between p-10 md:p-16 relative overflow-hidden text-on-primary">
            <div className="relative z-10">
              <div className="flex items-center gap-2.5 mb-12">
                <img src="/assets/img/logo-clean.svg" alt="" className="h-9 w-auto brightness-0 invert" />
                <span className="text-xl font-extrabold tracking-tight font-headline">OpoTime</span>
              </div>
              <h2 className="font-headline text-4xl md:text-5xl font-extrabold leading-tight mb-6">
                {step === 'pick'
                  ? 'Cuéntanos a qué oposición te presentas.'
                  : 'Configura tus temas de estudio.'}
              </h2>
              <p className="text-on-primary/80 text-lg leading-relaxed max-w-sm">
                {step === 'pick'
                  ? 'Personalizaremos tu experiencia según tu oposición para ayudarte a prepararte mejor.'
                  : 'Puedes añadir, modificar o eliminar temas en cualquier momento desde tu panel de temas.'}
              </p>
            </div>
            <div className="absolute -bottom-24 -right-24 w-64 h-64 bg-white/5 rounded-full blur-3xl pointer-events-none" />
            <div className="absolute top-1/2 -left-12 w-32 h-32 bg-secondary-container/20 rounded-full blur-2xl pointer-events-none" />
          </div>

          {/* Panel de contenido */}
          <div className="md:col-span-7 bg-surface-container-lowest p-10 md:p-16 flex flex-col justify-center">
            <div className="max-w-md w-full mx-auto">

              <div className="flex items-center gap-2.5 mb-8 md:hidden">
                <img src="/assets/img/logo-clean.svg" alt="" className="h-8 w-auto" />
                <span className="text-lg font-bold tracking-tight text-primary font-headline">OpoTime</span>
              </div>

              {/* Progress dots */}
              <div className="flex items-center gap-2 mb-8">
                <div className={`h-2 w-8 rounded-full transition-colors ${step === 'pick' ? 'bg-primary' : 'bg-primary/30'}`} />
                <div className={`h-2 w-8 rounded-full transition-colors ${step === 'topics' ? 'bg-primary' : 'bg-surface-container-highest'}`} />
              </div>

              <header className="mb-8">
                <h1 className="font-headline text-3xl font-extrabold text-on-background mb-2">
                  {step === 'pick' ? '¿A qué oposición te presentas?' : 'Temas de estudio'}
                </h1>
                <p className="text-on-surface-variant text-sm">
                  {step === 'pick'
                    ? 'Selecciona tu oposición de la lista o añade una nueva si no aparece.'
                    : chosenOposicion
                      ? `Oposición: ${chosenOposicion.name}`
                      : ''}
                </p>
              </header>

              {error && (
                <div className="mb-4 rounded-xl border border-error/20 bg-error-container px-4 py-3 text-sm text-on-error-container">
                  {error}
                </div>
              )}

              {step === 'pick' && (
                <OposicionPicker onSelect={handleOposicionSelected} />
              )}

              {step === 'pick' && loadingTopics && (
                <div className="mt-4 text-center text-sm text-outline">Buscando temas sugeridos...</div>
              )}

              {step === 'topics' && (
                <TopicsEditor
                  suggested={suggested}
                  saving={saving}
                  isAdmin={isAdmin}
                  onConfirm={(topics) => finish(topics)}
                  onSkip={() => finish([])}
                />
              )}
            </div>
          </div>
        </div>
      </main>
    </div>
  )
}
