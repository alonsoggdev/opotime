import { useState, useEffect, useRef } from 'react'
import { useAuth } from '../context/AuthContext'
import { useExams, useStartNewProcess, useUpdateProcess } from '../hooks/useExams'
import {
  fetchOposiciones,
  searchOposiciones,
  createOposicion,
  saveUserOposicion,
} from '../services/oposiciones'
import { PruebasList, inputClass, labelClass } from '../components/PruebasEditor'
import { useTopics } from '../hooks/useTopics'
import type { Oposicion } from '../types'

// ─── Oposición picker modal ───────────────────────────────────────────────────

function OposicionPickerModal({
  current,
  onSave,
  onClose,
}: {
  current: Oposicion | null
  onSave: (o: Oposicion) => void
  onClose: () => void
}) {
  const [all, setAll] = useState<Oposicion[]>([])
  const [filter, setFilter] = useState('')
  const [selected, setSelected] = useState<Oposicion | null>(current)
  const [showAddNew, setShowAddNew] = useState(false)
  const [newName, setNewName] = useState('')
  const [similar, setSimilar] = useState<Oposicion[]>([])
  const [searching, setSearching] = useState(false)
  const [loadingList, setLoadingList] = useState(true)
  const [saving, setSaving] = useState(false)
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(() => {
    fetchOposiciones()
      .then(setAll)
      .finally(() => setLoadingList(false))
  }, [])

  const filtered = filter.trim()
    ? all.filter((o) => o.name.toLowerCase().includes(filter.toLowerCase()))
    : all

  function handleNewNameChange(value: string) {
    setNewName(value)
    setSimilar([])
    if (debounceRef.current) clearTimeout(debounceRef.current)
    if (value.trim().length < 2) return
    debounceRef.current = setTimeout(async () => {
      setSearching(true)
      try { setSimilar(await searchOposiciones(value)) }
      finally { setSearching(false) }
    }, 350)
  }

  function pickExisting(o: Oposicion) {
    setSelected(o)
    setShowAddNew(false)
    setNewName('')
    setSimilar([])
  }

  async function handleSave() {
    if (!selected) return
    setSaving(true)
    try {
      let resolved = selected
      if (selected.id === -1) {
        resolved = await createOposicion(selected.name)
      }
      await saveUserOposicion(resolved.id)
      onSave(resolved)
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
      <div className="bg-surface rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <div className="flex items-center justify-between">
          <h2 className="font-headline font-bold text-lg text-on-surface">Cambiar oposición</h2>
          <button type="button" onClick={onClose} className="text-outline hover:text-on-surface transition-colors">
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>

        {selected ? (
          <div className="flex items-center gap-3 rounded-xl border border-primary/30 bg-primary/5 px-4 py-3">
            <span className="material-symbols-outlined text-primary text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>school</span>
            <span className="flex-1 font-semibold text-on-surface text-sm">{selected.name}</span>
            <button type="button" onClick={() => setSelected(null)} className="text-outline hover:text-error transition-colors">
              <span className="material-symbols-outlined text-xl">close</span>
            </button>
          </div>
        ) : (
          <>
            <div className="space-y-2">
              <div className="relative">
                <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-lg pointer-events-none">search</span>
                <input
                  type="text"
                  placeholder="Buscar oposición..."
                  value={filter}
                  onChange={(e) => setFilter(e.target.value)}
                  className="w-full pl-9 pr-4 py-2.5 rounded-xl border border-surface-container-highest bg-surface-container-low text-on-surface placeholder:text-outline-variant text-sm focus:outline-none focus:border-primary transition-colors"
                />
              </div>
              <div className="max-h-48 overflow-y-auto rounded-xl border border-surface-container-highest divide-y divide-surface-container-highest">
                {loadingList ? (
                  <div className="py-5 text-center text-sm text-outline">Cargando...</div>
                ) : filtered.length === 0 ? (
                  <div className="py-5 text-center text-sm text-outline">Sin resultados</div>
                ) : filtered.map((o) => (
                  <button key={o.id} type="button" onClick={() => pickExisting(o)}
                    className="w-full text-left px-4 py-3 hover:bg-surface-container-low transition-colors text-sm">
                    <span className="font-medium text-on-surface">{o.name}</span>
                    {o.user_count > 0 && (
                      <span className="ml-2 text-xs text-outline">{o.user_count} {o.user_count === 1 ? 'usuario' : 'usuarios'}</span>
                    )}
                  </button>
                ))}
              </div>
            </div>

            {!showAddNew ? (
              <button type="button" onClick={() => setShowAddNew(true)} className="text-sm text-primary hover:underline underline-offset-4 font-medium">
                ¿No encuentras la tuya? Añádela aquí
              </button>
            ) : (
              <div className="rounded-xl border border-surface-container-highest bg-surface-container-low p-4 space-y-3">
                <p className="text-sm font-semibold text-on-surface-variant">Añadir nueva oposición</p>
                <input
                  type="text" autoFocus
                  placeholder="Ej: Policía Nacional Escala Básica"
                  value={newName}
                  onChange={(e) => handleNewNameChange(e.target.value)}
                  className="w-full px-0 py-2 bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary text-on-surface placeholder:text-outline-variant text-sm outline-none transition-colors"
                />
                {(similar.length > 0 || searching) && (
                  <div className="space-y-1">
                    <p className="text-xs text-outline-variant font-medium">
                      {searching ? 'Buscando similares...' : '¿Es alguna de estas?'}
                    </p>
                    {!searching && similar.map((o) => (
                      <button key={o.id} type="button" onClick={() => pickExisting(o)}
                        className="block w-full text-left px-3 py-2 rounded-lg bg-surface-container hover:bg-surface-container-high transition-colors text-sm text-on-surface">
                        {o.name}
                      </button>
                    ))}
                  </div>
                )}
                <div className="flex gap-2 pt-1">
                  <button type="button" onClick={() => { setShowAddNew(false); setNewName(''); setSimilar([]) }}
                    className="text-sm text-outline hover:text-on-surface transition-colors">
                    Cancelar
                  </button>
                  {newName.trim().length >= 2 && (
                    <button type="button"
                      onClick={() => {
                        setSelected({ id: -1, name: newName.trim(), user_count: 0, created_at: '', updated_at: '' })
                        setShowAddNew(false)
                      }}
                      className="ml-auto text-sm font-semibold text-primary hover:underline underline-offset-4">
                      Crear «{newName.trim()}»
                    </button>
                  )}
                </div>
              </div>
            )}
          </>
        )}

        <div className="flex gap-3 pt-2">
          <button type="button" onClick={onClose}
            className="flex-1 py-2.5 rounded-xl border border-surface-container-highest text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low transition-colors">
            Cancelar
          </button>
          <button type="button" onClick={handleSave} disabled={!selected || saving}
            className="flex-1 signature-gradient text-on-primary font-bold text-sm py-2.5 rounded-xl shadow-lg shadow-primary/20 hover:scale-[1.02] active:scale-[0.98] transition-all disabled:opacity-40 disabled:cursor-not-allowed disabled:transform-none">
            {saving ? 'Guardando...' : 'Guardar'}
          </button>
        </div>
      </div>
    </div>
  )
}

// ─── Página principal ─────────────────────────────────────────────────────────

export function OposicionSettings() {
  const { user, refreshSession } = useAuth()
  const { data: examsData, isLoading: loadingExams } = useExams()
  const { data: topicsData } = useTopics()
  const updateProcess = useUpdateProcess()
  const startNew = useStartNewProcess()
  const [newName, setNewName] = useState<string | null>(null)

  const [allOposiciones, setAllOposiciones] = useState<Oposicion[]>([])
  const [showPicker, setShowPicker] = useState(false)
  const [editingName, setEditingName] = useState(false)
  const [processName, setProcessName] = useState('')
  const [confirmFinish, setConfirmFinish] = useState(false)

  useEffect(() => {
    fetchOposiciones().then(setAllOposiciones)
  }, [])

  const currentOposicion = user?.oposicion_id
    ? allOposiciones.find((o) => o.id === user.oposicion_id) ?? null
    : null

  const process = examsData?.process ?? null
  const exams = examsData?.exams ?? []
  const topics = topicsData?.topics ?? []
  const failedEliminatory = exams.some((e) => e.is_eliminatory && e.status === 'failed')

  async function handleOposicionSaved(o: Oposicion) {
    setShowPicker(false)
    await refreshSession()
    setAllOposiciones((prev) =>
      prev.some((x) => x.id === o.id) ? prev.map((x) => (x.id === o.id ? o : x)) : [...prev, o],
    )
  }

  function saveName() {
    if (processName.trim()) updateProcess.mutate({ name: processName.trim() })
    setEditingName(false)
  }

  return (
    <div className="max-w-xl mx-auto px-4 py-8">
      <h1 className="font-headline font-bold text-2xl text-on-surface mb-1">Mi proceso</h1>
      <p className="text-sm text-on-surface-variant mb-8">Tu oposición y todas las pruebas de las que consta</p>

      {/* Sección: Mi oposición */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5 mb-6">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-3">Mi oposición</h2>

        {currentOposicion ? (
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-full bg-secondary-container text-on-secondary-container flex items-center justify-center shrink-0">
              <span className="material-symbols-outlined text-xl" style={{ fontVariationSettings: "'FILL' 1" }}>school</span>
            </div>
            <div className="flex-1 min-w-0">
              <p className="text-sm font-semibold text-on-surface truncate">{currentOposicion.name}</p>
              <p className="text-xs text-on-surface-variant mt-0.5">
                {currentOposicion.user_count} {currentOposicion.user_count === 1 ? 'usuario estudia' : 'usuarios estudian'} esta oposición
              </p>
            </div>
            <button
              type="button"
              onClick={() => setShowPicker(true)}
              className="shrink-0 text-sm font-semibold text-primary hover:underline underline-offset-4"
            >
              Cambiar
            </button>
          </div>
        ) : (
          <div className="flex items-center justify-between">
            <p className="text-sm text-on-surface-variant">No tienes ninguna oposición configurada.</p>
            <button
              type="button"
              onClick={() => setShowPicker(true)}
              className="text-sm font-semibold text-primary hover:underline underline-offset-4"
            >
              Añadir
            </button>
          </div>
        )}

        {process && (
          <div className="mt-4 pt-4 border-t border-outline-variant/30">
            <p className={labelClass}>Convocatoria</p>
            {editingName ? (
              <div className="flex gap-2">
                <input
                  type="text"
                  autoFocus
                  value={processName}
                  onChange={(e) => setProcessName(e.target.value)}
                  onKeyDown={(e) => { if (e.key === 'Enter') saveName(); if (e.key === 'Escape') setEditingName(false) }}
                  className={inputClass}
                />
                <button type="button" onClick={saveName} className="shrink-0 text-sm font-semibold text-primary px-2">Guardar</button>
              </div>
            ) : (
              <div className="flex items-center justify-between gap-3">
                <p className="text-sm font-semibold text-on-surface">{process.name}</p>
                <button type="button" onClick={() => { setProcessName(process.name); setEditingName(true) }}
                  className="shrink-0 text-sm font-semibold text-primary hover:underline underline-offset-4">
                  Renombrar
                </button>
              </div>
            )}
          </div>
        )}
      </div>

      {/* Proceso terminado */}
      {process?.finished_at && (
        <div className="flex items-start gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-low px-5 py-4 mb-6">
          <span className="material-symbols-outlined text-primary shrink-0">flag</span>
          <div className="flex-1">
            <p className="text-sm font-semibold text-on-surface">
              Diste este proceso por terminado el {new Date(process.finished_at.replace(' ', 'T')).toLocaleDateString('es-ES')}
            </p>
            <div className="flex gap-4 mt-1 flex-wrap">
              <button type="button" onClick={() => updateProcess.mutate({ finished: false })}
                className="text-sm font-semibold text-primary hover:underline underline-offset-4">
                Reabrir proceso
              </button>
              {newName === null && (
                <button type="button" onClick={() => setNewName('')}
                  className="text-sm font-semibold text-primary hover:underline underline-offset-4">
                  Empezar nueva convocatoria
                </button>
              )}
            </div>
            {newName !== null && (
              <div className="mt-3 space-y-2">
                <p className="text-xs text-on-surface-variant">
                  Se copian tus pruebas (sin fechas ni resultados) y tu temario y tu progreso pasan a la nueva convocatoria.
                  Este proceso quedará como historial.
                </p>
                <div className="flex gap-2">
                  <input type="text" autoFocus value={newName} onChange={(e) => setNewName(e.target.value)}
                    placeholder={`Nombre (por defecto: ${process.name})`} className={inputClass} />
                  <button type="button" disabled={startNew.isPending}
                    onClick={() => startNew.mutate(newName.trim() || undefined, { onSuccess: () => setNewName(null) })}
                    className="shrink-0 px-4 rounded-xl text-sm font-semibold bg-primary text-on-primary disabled:opacity-50">
                    {startNew.isPending ? 'Creando…' : 'Empezar'}
                  </button>
                  <button type="button" onClick={() => setNewName(null)}
                    className="shrink-0 px-3 rounded-xl text-sm font-semibold text-on-surface-variant hover:bg-surface-container">
                    Cancelar
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Sección: Pruebas */}
      {loadingExams ? (
        <div className="text-sm text-outline text-center py-4">Cargando...</div>
      ) : (
        <PruebasList exams={exams} topics={topics} />
      )}

      {/* Terminar el proceso: siempre a mano */}
      {process && !process.finished_at && exams.length > 0 && (
        <div className="mt-8 pt-6 border-t border-outline-variant/30">
          {failedEliminatory && (
            <p className="text-xs text-on-surface-variant mb-3">
              Has marcado como no superada una prueba eliminatoria. Si este proceso ha terminado para ti, puedes cerrarlo.
            </p>
          )}
          {confirmFinish ? (
            <div className="flex items-center gap-3 flex-wrap">
              <p className="text-sm text-on-surface">¿Dar este proceso por terminado?</p>
              <button type="button" onClick={() => setConfirmFinish(false)}
                className="px-3 py-1.5 rounded-lg text-sm font-semibold text-on-surface-variant hover:bg-surface-container">
                Cancelar
              </button>
              <button type="button"
                onClick={() => updateProcess.mutate({ finished: true }, { onSuccess: () => setConfirmFinish(false) })}
                className="px-3 py-1.5 rounded-lg text-sm font-semibold bg-primary text-on-primary">
                Sí, terminar
              </button>
            </div>
          ) : (
            <button type="button" onClick={() => setConfirmFinish(true)}
              className="text-sm font-semibold text-on-surface-variant hover:text-on-surface inline-flex items-center gap-1">
              <span className="material-symbols-outlined text-base">flag</span>
              Dar el proceso por terminado
            </button>
          )}
        </div>
      )}

      {showPicker && (
        <OposicionPickerModal
          current={currentOposicion}
          onSave={handleOposicionSaved}
          onClose={() => setShowPicker(false)}
        />
      )}
    </div>
  )
}
