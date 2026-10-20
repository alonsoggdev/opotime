import { useState, useEffect, useMemo, useRef } from 'react'
import { useAuth } from '../context/AuthContext'
import { useExams, useCreateExam, useUpdateExam } from '../hooks/useExams'
import {
  fetchOposiciones,
  searchOposiciones,
  createOposicion,
  saveUserOposicion,
} from '../services/oposiciones'
import { ExamFormatFields } from '../components/ExamFormatFields'
import { blocksFromTopics, examFormatPayload, examFormatValueFrom, hasDevelopment } from '../utils/examFormat'
import { useTopics } from '../hooks/useTopics'
import type { ExamFormatValue } from '../utils/examFormat'
import type { Exam, Oposicion } from '../types'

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

// ─── Exam form ────────────────────────────────────────────────────────────────

interface ExamFormData {
  name: string
  exam_date: string
  topics_per_draw: string
  topics_to_develop: string
  format: ExamFormatValue
}

function ExamForm({
  exam,
  onSave,
  onCreate,
}: {
  exam: Exam | null
  onSave: (id: number, data: ExamFormData) => Promise<void>
  onCreate: (data: ExamFormData) => Promise<void>
}) {
  const examId = (exam?.exam_id ?? exam?.id) as number
  const [name, setName] = useState(exam?.name ?? '')
  const [examDate, setExamDate] = useState(exam?.exam_date ?? '')
  const [topicsPerDraw, setTopicsPerDraw] = useState(exam?.topics_per_draw?.toString() ?? '')
  const [topicsToDevelop, setTopicsToDevelop] = useState(exam?.topics_to_develop?.toString() ?? '')
  const [format, setFormat] = useState<ExamFormatValue>(() => examFormatValueFrom(exam))
  const { data: topicsData } = useTopics()
  const blocks = useMemo(() => blocksFromTopics(topicsData?.topics ?? []), [topicsData])
  const [saving, setSaving] = useState(false)
  const [saved, setSaved] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    setName(exam?.name ?? '')
    setExamDate(exam?.exam_date ?? '')
    setTopicsPerDraw(exam?.topics_per_draw?.toString() ?? '')
    setTopicsToDevelop(exam?.topics_to_develop?.toString() ?? '')
    setFormat(examFormatValueFrom(exam))
  }, [exam])

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!name.trim()) { setError('El nombre es obligatorio.'); return }
    setSaving(true)
    setError('')
    setSaved(false)
    try {
      const data = { name: name.trim(), exam_date: examDate, topics_per_draw: topicsPerDraw, topics_to_develop: topicsToDevelop, format }
      if (exam) {
        await onSave(examId, data)
      } else {
        await onCreate(data)
      }
      setSaved(true)
      setTimeout(() => setSaved(false), 3000)
    } catch {
      setError('No se pudo guardar. Inténtalo de nuevo.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      {error && (
        <div className="flex items-center gap-2 text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">
          <span className="material-symbols-outlined text-base shrink-0">error</span>
          {error}
        </div>
      )}
      {saved && (
        <div className="flex items-center gap-2 text-sm bg-surface-container border border-outline-variant/50 rounded-xl px-4 py-3">
          <span className="material-symbols-outlined text-base text-primary shrink-0">check_circle</span>
          Guardado correctamente.
        </div>
      )}

      <div>
        <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Nombre de la convocatoria</label>
        <input
          type="text"
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="Ej: OPE 2025 Turno libre"
          className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
        />
      </div>

      <div>
        <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Fecha del examen</label>
        <input
          type="date"
          value={examDate}
          onChange={(e) => setExamDate(e.target.value)}
          className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
        />
      </div>

      <ExamFormatFields value={format} onChange={setFormat} blocks={blocks} />

      {hasDevelopment(format.exam_format) && (
        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Temas en el sorteo</label>
            <input
              type="number"
              min="1"
              value={topicsPerDraw}
              onChange={(e) => setTopicsPerDraw(e.target.value)}
              placeholder="3"
              className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Temas a desarrollar</label>
            <input
              type="number"
              min="1"
              value={topicsToDevelop}
              onChange={(e) => setTopicsToDevelop(e.target.value)}
              placeholder="1"
              className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors"
            />
          </div>
        </div>
      )}

      <button
        type="submit"
        disabled={saving}
        className="w-full bg-primary text-on-primary font-semibold text-sm py-2.5 rounded-xl hover:bg-primary/90 active:scale-[.98] transition-all disabled:opacity-50 disabled:cursor-not-allowed"
      >
        {saving ? 'Guardando…' : exam ? 'Guardar cambios' : 'Crear examen'}
      </button>
    </form>
  )
}

// ─── Main page ────────────────────────────────────────────────────────────────

export function OposicionSettings() {
  const { user, refreshSession } = useAuth()
  const { data: examsData, isLoading: loadingExams } = useExams()
  const { mutateAsync: createExamMutation } = useCreateExam()
  const { mutateAsync: updateExamMutation } = useUpdateExam()

  const [allOposiciones, setAllOposiciones] = useState<Oposicion[]>([])
  const [showPicker, setShowPicker] = useState(false)

  useEffect(() => {
    fetchOposiciones().then(setAllOposiciones)
  }, [])

  const currentOposicion = user?.oposicion_id
    ? allOposiciones.find((o) => o.id === user.oposicion_id) ?? null
    : null

  const exam = examsData?.exams[0] ?? null

  async function handleOposicionSaved(o: Oposicion) {
    setShowPicker(false)
    await refreshSession()
    setAllOposiciones((prev) =>
      prev.some((x) => x.id === o.id) ? prev.map((x) => (x.id === o.id ? o : x)) : [...prev, o],
    )
  }

  async function handleExamSave(id: number, data: ExamFormData) {
    await updateExamMutation({
      id,
      payload: {
        name: data.name || undefined,
        exam_date: data.exam_date || null,
        topics_per_draw: data.topics_per_draw ? parseInt(data.topics_per_draw, 10) : null,
        topics_to_develop: data.topics_to_develop ? parseInt(data.topics_to_develop, 10) : null,
        ...examFormatPayload(data.format),
      },
    })
  }

  async function handleExamCreate(data: ExamFormData) {
    await createExamMutation({
      name: data.name,
      exam_date: data.exam_date || undefined,
      topics_per_draw: data.topics_per_draw ? parseInt(data.topics_per_draw, 10) : undefined,
      topics_to_develop: data.topics_to_develop ? parseInt(data.topics_to_develop, 10) : undefined,
      ...examFormatPayload(data.format),
    })
  }

  return (
    <div className="max-w-xl mx-auto px-4 py-8">
      <h1 className="font-headline font-bold text-2xl text-on-surface mb-1">Oposición</h1>
      <p className="text-sm text-on-surface-variant mb-8">Gestiona tu oposición y los detalles del examen</p>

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
      </div>

      {/* Sección: Mi examen */}
      <div className="bg-surface-container-lowest border border-outline-variant/50 rounded-2xl p-5">
        <h2 className="text-sm font-semibold text-on-surface-variant uppercase tracking-wide mb-4">Datos del examen</h2>
        <p className="text-xs text-on-surface-variant mb-4">
          Configura los detalles de tu convocatoria: fecha, formato del examen y, según el formato, los temas del sorteo o las preguntas del test.
        </p>

        {loadingExams ? (
          <div className="text-sm text-outline text-center py-4">Cargando...</div>
        ) : (
          <ExamForm
            exam={exam}
            onSave={handleExamSave}
            onCreate={handleExamCreate}
          />
        )}
      </div>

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
