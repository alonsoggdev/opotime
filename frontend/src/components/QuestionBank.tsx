import { useEffect, useMemo, useState } from 'react'
import type { ChangeEvent, FormEvent, ReactNode } from 'react'
import { useTopics } from '../hooks/useTopics'
import {
  useQuestions, useQuestionsPage, useCreateQuestion, useUpdateQuestion, useDeleteQuestion,
  useDeleteQuestionsBatch, useAssignQuestions, useImportQuestions,
} from '../hooks/useQuestions'
import { BlockSelect } from './BlockSelect'
import { parseQuestionList } from '../utils/parseQuestionList'
import type { ParseQuestionsResult } from '../utils/parseQuestionList'
import type { Question, UserTopic } from '../types'

const LETTERS = 'abcdefghij'

type Filter = 'all' | 'untagged' | `topic:${number}` | `block:${number}`

// ─── Selector de tema / bloque ────────────────────────────────────────────────
// Si se elige tema, el bloque se deduce del tema. El bloque solo se elige a mano sin tema.

export interface LinkValue {
  topic_id: number | null
  category_id: number | null
}

export function LinkPicker({
  topics,
  value,
  onChange,
}: {
  topics: UserTopic[]
  value: LinkValue
  onChange: (value: LinkValue) => void
}) {
  const topic = topics.find((t) => Number(t.topic_id) === value.topic_id) ?? null

  return (
    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Tema (opcional)</label>
        <select
          value={value.topic_id ?? ''}
          onChange={(e) => onChange({ topic_id: e.target.value ? Number(e.target.value) : null, category_id: e.target.value ? null : value.category_id })}
          className="w-full bg-surface border border-outline-variant rounded-xl px-3 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
        >
          <option value="">Sin tema</option>
          {topics.map((t) => (
            <option key={t.topic_id} value={Number(t.topic_id)}>
              {t.topic_number}. {t.title}
            </option>
          ))}
        </select>
      </div>
      <div>
        <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Bloque (opcional)</label>
        {topic ? (
          <p className="px-3 py-2.5 rounded-xl bg-surface-container text-sm text-on-surface-variant truncate">
            {topic.category ?? 'El tema no tiene bloque'}
          </p>
        ) : (
          <BlockSelect value={value.category_id} onChange={(id) => onChange({ topic_id: null, category_id: id })} />
        )}
      </div>
    </div>
  )
}

function Modal({ title, onClose, children, wide = false }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm" onClick={onClose}>
      <div
        className={`bg-surface rounded-2xl shadow-xl w-full ${wide ? 'max-w-2xl' : 'max-w-md'} max-h-[90vh] overflow-y-auto p-6`}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between mb-4">
          <h3 className="text-lg font-headline font-bold text-on-surface">{title}</h3>
          <button type="button" onClick={onClose} className="text-outline hover:text-on-surface transition-colors">
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>
        {children}
      </div>
    </div>
  )
}

// ─── Editor de pregunta ───────────────────────────────────────────────────────

interface OptionDraft { key: string; option_id?: number; text: string; is_correct: boolean }

function uid() {
  return Math.random().toString(36).slice(2)
}

function QuestionEditor({
  question,
  topics,
  defaultOptions,
  examId,
  onClose,
}: {
  question: Question | null
  topics: UserTopic[]
  defaultOptions: number
  // Prueba tipo test a la que se asignan las preguntas nuevas
  examId: number | null
  onClose: () => void
}) {
  const [statement, setStatement] = useState(question?.statement ?? '')
  const [explanation, setExplanation] = useState(question?.explanation ?? '')
  const [link, setLink] = useState<LinkValue>({
    topic_id: question?.topic_id ? Number(question.topic_id) : null,
    category_id: question?.category_id ?? null,
  })
  const [options, setOptions] = useState<OptionDraft[]>(() =>
    question
      ? question.options.map((o) => ({ key: uid(), option_id: Number(o.id), text: o.text, is_correct: Number(o.is_correct) === 1 }))
      : Array.from({ length: defaultOptions }, () => ({ key: uid(), text: '', is_correct: false })),
  )
  const [error, setError] = useState('')
  const create = useCreateQuestion()
  const update = useUpdateQuestion()
  const saving = create.isPending || update.isPending

  function setOption(key: string, patch: Partial<OptionDraft>) {
    setOptions((prev) => prev.map((o) => (o.key === key ? { ...o, ...patch } : o)))
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault()
    const filled = options.filter((o) => o.text.trim() !== '')
    if (!statement.trim()) return setError('Escribe el enunciado.')
    if (filled.length < 2) return setError('Añade al menos 2 respuestas.')
    if (!filled.some((o) => o.is_correct)) return setError('Marca al menos una respuesta correcta.')

    const payload = {
      statement: statement.trim(),
      explanation: explanation.trim() || null,
      topic_id: link.topic_id,
      category_id: link.category_id,
      options: filled.map((o) => ({ option_id: o.option_id, text: o.text.trim(), is_correct: o.is_correct })),
    }
    setError('')
    try {
      if (question) await update.mutateAsync({ id: Number(question.id), payload })
      else await create.mutateAsync({ ...payload, exam_id: examId })
      onClose()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo guardar.')
    }
  }

  return (
    <Modal title={question ? 'Editar pregunta' : 'Nueva pregunta'} onClose={onClose} wide>
      <form onSubmit={handleSubmit} className="space-y-5">
        <div>
          <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Enunciado</label>
          <textarea
            value={statement}
            onChange={(e) => setStatement(e.target.value)}
            rows={3}
            autoFocus
            placeholder="¿Qué artículo de la Constitución…?"
            className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface resize-y focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
          />
        </div>

        <div className="space-y-2">
          <div className="flex items-center justify-between">
            <p className="text-xs font-semibold text-on-surface-variant">Respuestas</p>
            <p className="text-xs text-on-surface-variant">Marca las correctas (puede haber varias)</p>
          </div>
          {options.map((o, i) => (
            <div key={o.key} className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => setOption(o.key, { is_correct: !o.is_correct })}
                title={o.is_correct ? 'Correcta' : 'Marcar como correcta'}
                className={`w-9 h-9 shrink-0 rounded-lg flex items-center justify-center text-sm font-bold transition-all active:scale-95 ${
                  o.is_correct ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                }`}
              >
                {o.is_correct ? <span className="material-symbols-outlined text-lg">check</span> : LETTERS[i]}
              </button>
              <input
                type="text"
                value={o.text}
                onChange={(e) => setOption(o.key, { text: e.target.value })}
                placeholder={`Respuesta ${LETTERS[i]}`}
                className="flex-1 min-w-0 bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
              />
              <button
                type="button"
                onClick={() => setOptions((prev) => prev.filter((x) => x.key !== o.key))}
                disabled={options.length <= 2}
                className="text-outline hover:text-error transition-colors disabled:opacity-30"
              >
                <span className="material-symbols-outlined text-lg">delete</span>
              </button>
            </div>
          ))}
          {options.length < LETTERS.length && (
            <button
              type="button"
              onClick={() => setOptions((prev) => [...prev, { key: uid(), text: '', is_correct: false }])}
              className="flex items-center gap-1 text-sm text-primary font-medium hover:underline underline-offset-4"
            >
              <span className="material-symbols-outlined text-base">add</span>
              Añadir respuesta
            </button>
          )}
        </div>

        <LinkPicker topics={topics} value={link} onChange={setLink} />

        <div>
          <label className="block text-xs font-semibold text-on-surface-variant mb-1.5">Explicación (opcional)</label>
          <textarea
            value={explanation}
            onChange={(e) => setExplanation(e.target.value)}
            rows={(question?.explanation?.length ?? 0) > 150 ? 8 : 2}
            placeholder="Se muestra al corregir el test"
            className="w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface resize-y focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
          />
        </div>

        {error && <p className="text-sm text-error">{error}</p>}

        <div className="flex gap-3">
          <button type="button" onClick={onClose} className="flex-1 py-2.5 rounded-xl border border-outline-variant text-sm font-semibold text-on-surface-variant hover:bg-surface-container-low">
            Cancelar
          </button>
          <button
            type="submit"
            disabled={saving}
            className="flex-1 signature-gradient text-on-primary font-bold text-sm py-2.5 rounded-xl transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50"
          >
            {saving ? 'Guardando…' : 'Guardar'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

// ─── Importación masiva ───────────────────────────────────────────────────────

const IMPORT_EXAMPLE = `1. ¿Qué artículo de la Constitución proclama la soberanía nacional?
a) Artículo 1.2 *
b) Artículo 2
c) Artículo 9
d) Artículo 14

2. Señale las respuestas correctas:
a) Primera
b) Segunda
c) Tercera
Respuesta: a, c
Explicación: texto opcional que se verá al corregir`

function ImportModal({ topics, examId, onClose }: { topics: UserTopic[]; examId: number | null; onClose: () => void }) {
  const [text, setText] = useState('')
  const [parsed, setParsed] = useState<ParseQuestionsResult | null>(null)
  const [link, setLink] = useState<LinkValue>({ topic_id: null, category_id: null })
  const [done, setDone] = useState<number | null>(null)
  const importMutation = useImportQuestions()

  function handleFile(e: ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0]
    if (!file) return
    file.text().then((content) => {
      setText(content)
      setParsed(parseQuestionList(content))
    })
    e.target.value = ''
  }

  async function handleImport() {
    if (!parsed || parsed.questions.length === 0) return
    const result = await importMutation.mutateAsync({
      questions: parsed.questions,
      topic_id: link.topic_id,
      category_id: link.category_id,
      exam_id: examId,
    })
    setDone(result.imported)
  }

  if (done !== null) {
    return (
      <Modal title="Importar preguntas" onClose={onClose}>
        <div className="text-center py-6 space-y-3">
          <span className="material-symbols-outlined text-5xl text-primary" style={{ fontVariationSettings: "'FILL' 1" }}>check_circle</span>
          <p className="font-semibold text-on-surface">{done} preguntas importadas</p>
          <button type="button" onClick={onClose} className="signature-gradient text-on-primary font-bold text-sm px-6 py-2.5 rounded-xl">
            Hecho
          </button>
        </div>
      </Modal>
    )
  }

  return (
    <Modal title="Importar preguntas" onClose={onClose} wide>
      <div className="space-y-4">
        <p className="text-sm text-on-surface-variant leading-relaxed">
          Pega tus preguntas o sube un archivo <code className="bg-surface-container px-1 rounded text-primary">.txt</code>.
          Numera cada pregunta, pon las respuestas como <code className="bg-surface-container px-1 rounded text-primary">a) b) c)</code> y
          marca las correctas con <code className="bg-surface-container px-1 rounded text-primary">*</code> o con una línea
          {' '}<code className="bg-surface-container px-1 rounded text-primary">Respuesta: b</code>.
        </p>

        <textarea
          value={text}
          onChange={(e) => { setText(e.target.value); setParsed(null) }}
          rows={10}
          placeholder={IMPORT_EXAMPLE}
          className="w-full bg-surface-container-low border border-surface-container-highest rounded-xl px-4 py-3 text-sm font-mono text-on-surface placeholder:text-outline-variant resize-y outline-none focus:border-primary"
        />

        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => setParsed(parseQuestionList(text))}
            disabled={!text.trim()}
            className="flex-1 py-2.5 rounded-xl font-bold border-2 border-outline-variant text-on-surface hover:bg-surface-container-high transition-all active:scale-95 disabled:opacity-50 text-sm"
          >
            Analizar
          </button>
          <label className="flex-1 py-2.5 rounded-xl font-bold border-2 border-dashed border-outline-variant text-on-surface-variant hover:bg-surface-container-low transition-all text-sm text-center cursor-pointer">
            Subir .txt
            <input type="file" accept=".txt,text/plain" onChange={handleFile} className="hidden" />
          </label>
        </div>

        {parsed && (
          <div className="space-y-3">
            <p className="text-sm font-semibold text-on-surface">
              {parsed.questions.length} preguntas listas para importar
              {parsed.errors.length > 0 && <span className="text-error"> · {parsed.errors.length} con errores (se omitirán)</span>}
            </p>

            {parsed.errors.length > 0 && (
              <ul className="max-h-32 overflow-y-auto rounded-xl border border-error/20 bg-error-container/40 divide-y divide-error/10 text-xs">
                {parsed.errors.map((e) => (
                  <li key={e.number} className="px-3 py-2 text-on-error-container">
                    <strong>#{e.number}</strong> «{e.preview}»: {e.message}
                  </li>
                ))}
              </ul>
            )}

            {parsed.questions.length > 0 && (
              <>
                <ul className="max-h-40 overflow-y-auto rounded-xl border border-outline-variant divide-y divide-outline-variant/50">
                  {parsed.questions.map((q, i) => (
                    <li key={i} className="px-4 py-2 bg-surface-container-lowest text-sm">
                      <p className="text-on-surface truncate">{q.statement}</p>
                      <p className="text-xs text-on-surface-variant">
                        {q.options.length} respuestas · correcta{q.options.filter((o) => o.is_correct).length > 1 ? 's' : ''}:{' '}
                        {q.options.map((o, j) => (o.is_correct ? LETTERS[j] : null)).filter(Boolean).join(', ')}
                      </p>
                    </li>
                  ))}
                </ul>

                <div className="space-y-2">
                  <p className="text-xs text-on-surface-variant">Asignar todas a un tema o bloque (opcional):</p>
                  <LinkPicker topics={topics} value={link} onChange={setLink} />
                </div>

                {importMutation.error && <p className="text-sm text-error">{importMutation.error.message}</p>}

                <button
                  type="button"
                  onClick={handleImport}
                  disabled={importMutation.isPending}
                  className="signature-gradient w-full py-2.5 rounded-xl text-on-primary font-bold text-sm transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50"
                >
                  {importMutation.isPending ? 'Importando…' : `Importar ${parsed.questions.length} preguntas`}
                </button>
              </>
            )}
          </div>
        )}
      </div>
    </Modal>
  )
}

// ─── Asignación masiva ────────────────────────────────────────────────────────

function AssignModal({ ids, topics, onClose, onDone }: { ids: number[]; topics: UserTopic[]; onClose: () => void; onDone: () => void }) {
  const [link, setLink] = useState<LinkValue>({ topic_id: null, category_id: null })
  const assign = useAssignQuestions()

  async function handleSave() {
    await assign.mutateAsync({ ids, topicId: link.topic_id, categoryId: link.category_id })
    onDone()
  }

  return (
    <Modal title={`Clasificar ${ids.length} ${ids.length === 1 ? 'pregunta' : 'preguntas'}`} onClose={onClose}>
      <div className="space-y-4">
        <LinkPicker topics={topics} value={link} onChange={setLink} />
        {assign.error && <p className="text-sm text-error">{assign.error.message}</p>}
        <button
          type="button"
          onClick={handleSave}
          disabled={assign.isPending}
          className="signature-gradient w-full py-2.5 rounded-xl text-on-primary font-bold text-sm disabled:opacity-50"
        >
          {assign.isPending ? 'Guardando…' : 'Guardar'}
        </button>
      </div>
    </Modal>
  )
}

// ─── Tarjeta de pregunta ──────────────────────────────────────────────────────

export function QuestionLinkChip({ question }: { question: Pick<Question, 'topic_id' | 'topic_number' | 'topic_title' | 'category_name'> }) {
  if (question.topic_id) {
    return (
      <span className="text-xs px-2 py-0.5 rounded-full bg-secondary-container text-on-secondary-container font-medium truncate max-w-full">
        T{question.topic_number} · {question.topic_title}
      </span>
    )
  }
  if (question.category_name) {
    return (
      <span className="text-xs px-2 py-0.5 rounded-full bg-surface-container-high text-on-surface-variant font-medium">
        {question.category_name}
      </span>
    )
  }
  return <span className="text-xs px-2 py-0.5 rounded-full bg-surface-container text-outline font-medium">Sin clasificar</span>
}

function QuestionCard({
  question,
  selected,
  onToggle,
  onEdit,
  onDelete,
}: {
  question: Question
  selected: boolean
  onToggle: () => void
  onEdit: () => void
  onDelete: () => void
}) {
  const answered = Number(question.times_answered)
  const correct = Number(question.times_correct)

  return (
    <div className={`bg-surface-container-lowest rounded-xl px-4 py-3 border transition-colors ${selected ? 'border-primary' : 'border-transparent'}`}>
      <div className="flex items-start gap-3">
        <input type="checkbox" checked={selected} onChange={onToggle} className="mt-1 w-4 h-4 accent-primary shrink-0" />
        <div className="flex-1 min-w-0 space-y-2">
          <p className="text-sm font-semibold text-on-surface whitespace-pre-line">{question.statement}</p>
          <ul className="space-y-0.5">
            {question.options.map((o, i) => {
              const ok = Number(o.is_correct) === 1
              return (
                <li key={o.id} className={`text-xs flex gap-1.5 ${ok ? 'text-primary font-semibold' : 'text-on-surface-variant'}`}>
                  <span className="shrink-0">{LETTERS[i]})</span>
                  <span>{o.text}</span>
                  {ok && <span className="material-symbols-outlined text-sm shrink-0">check</span>}
                </li>
              )
            })}
          </ul>
          <div className="flex flex-wrap items-center gap-2">
            <QuestionLinkChip question={question} />
            {answered > 0 && (
              <span className="text-xs text-on-surface-variant">
                {correct}/{answered} aciertos
              </span>
            )}
          </div>
        </div>
        <div className="flex flex-col gap-1 shrink-0">
          <button type="button" onClick={onEdit} className="text-outline hover:text-primary transition-colors" title="Editar">
            <span className="material-symbols-outlined text-lg">edit</span>
          </button>
          <button type="button" onClick={onDelete} className="text-outline hover:text-error transition-colors" title="Eliminar">
            <span className="material-symbols-outlined text-lg">delete</span>
          </button>
        </div>
      </div>
    </div>
  )
}

// ─── Componente principal ─────────────────────────────────────────────────────

export function QuestionBank({ defaultOptions, examId = null }: { defaultOptions: number; examId?: number | null }) {
  // Resumen ligero de todo el banco (contadores y bloques); el listado se pide paginado
  const { data: summary = [] } = useQuestions()
  const { data: topicsData } = useTopics()
  const topics = useMemo(() => topicsData?.topics ?? [], [topicsData])
  const deleteOne = useDeleteQuestion()
  const deleteMany = useDeleteQuestionsBatch()

  const [filter, setFilter] = useState<Filter>('all')
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [editing, setEditing] = useState<Question | 'new' | null>(null)
  const [showImport, setShowImport] = useState(false)
  const [showAssign, setShowAssign] = useState(false)

  useEffect(() => {
    const t = setTimeout(() => setDebouncedSearch(search.trim()), 300)
    return () => clearTimeout(t)
  }, [search])

  const { data: pages, isLoading, isFetching, hasNextPage, fetchNextPage, isFetchingNextPage } = useQuestionsPage(filter, debouncedSearch)
  const visible = useMemo(() => pages?.pages.flatMap((p) => p.questions) ?? [], [pages])
  const matching = pages?.pages[0]?.total ?? 0
  const total = summary.length

  // Bloques que usan los temas del usuario o las propias preguntas
  const blocks = useMemo(() => {
    const map = new Map<number, string>()
    topics.forEach((t) => { if (t.category_id && t.category) map.set(Number(t.category_id), t.category) })
    summary.forEach((q) => { if (!q.topic_id && q.category_id && q.category_name) map.set(Number(q.category_id), q.category_name) })
    return [...map.entries()].sort((a, b) => a[1].localeCompare(b[1]))
  }, [topics, summary])

  const untaggedCount = summary.filter((q) => !q.topic_id && !q.category_id).length

  const allVisibleSelected = visible.length > 0 && visible.every((q) => selected.has(Number(q.id)))

  function toggle(id: number) {
    setSelected((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  function toggleAllVisible() {
    setSelected(allVisibleSelected ? new Set() : new Set(visible.map((q) => Number(q.id))))
  }

  async function handleDelete(q: Question) {
    if (!window.confirm('¿Eliminar esta pregunta?')) return
    await deleteOne.mutateAsync(Number(q.id))
    setSelected((prev) => { const next = new Set(prev); next.delete(Number(q.id)); return next })
  }

  async function handleDeleteSelected() {
    if (!window.confirm(`¿Eliminar ${selected.size} preguntas?`)) return
    await deleteMany.mutateAsync([...selected])
    setSelected(new Set())
  }

  if (isLoading) {
    return (
      <div className="space-y-2 animate-pulse">
        {Array.from({ length: 4 }).map((_, i) => <div key={i} className="h-24 bg-surface-container rounded-xl" />)}
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <p className="text-sm text-on-surface-variant flex-1 min-w-[10rem]">
          {total} {total === 1 ? 'pregunta' : 'preguntas'} en tu banco
        </p>
        <button
          type="button"
          onClick={() => setShowImport(true)}
          className="flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold bg-surface-container text-on-surface hover:bg-surface-container-high active:scale-95 transition-all"
        >
          <span className="material-symbols-outlined text-base">upload</span>
          Importar
        </button>
        <button
          type="button"
          onClick={() => setEditing('new')}
          className="flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-bold signature-gradient text-on-primary hover:scale-105 active:scale-95 transition-all"
        >
          <span className="material-symbols-outlined text-base">add</span>
          Nueva
        </button>
      </div>

      {untaggedCount > 0 && filter !== 'untagged' && (
        <button
          type="button"
          onClick={() => setFilter('untagged')}
          className="w-full flex items-start gap-3 text-left rounded-xl border border-tertiary/20 bg-tertiary/5 px-4 py-3 hover:bg-tertiary/10 transition-colors"
        >
          <span className="material-symbols-outlined text-tertiary text-xl shrink-0">label_off</span>
          <span className="text-sm text-on-surface">
            <strong>{untaggedCount} {untaggedCount === 1 ? 'pregunta' : 'preguntas'} sin clasificar.</strong>{' '}
            <span className="text-on-surface-variant">
              Cuentan para la nota del test, pero no ajustan tu plan de repasos. Asígnales un tema para que sí lo hagan.
            </span>
          </span>
        </button>
      )}

      {total > 0 && (
        <div className="flex flex-col sm:flex-row gap-2">
          <div className="relative flex-1">
            <span className="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-lg pointer-events-none">search</span>
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Buscar…"
              className="w-full pl-9 pr-3 py-2 rounded-xl border border-outline-variant bg-surface text-sm text-on-surface focus:outline-none focus:border-primary"
            />
          </div>
          <select
            value={filter}
            onChange={(e) => setFilter(e.target.value as Filter)}
            className="sm:w-60 bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:border-primary"
          >
            <option value="all">Todas</option>
            <option value="untagged">Sin clasificar ({untaggedCount})</option>
            {blocks.length > 0 && (
              <optgroup label="Bloques">
                {blocks.map(([id, name]) => <option key={id} value={`block:${id}`}>{name}</option>)}
              </optgroup>
            )}
            {topics.length > 0 && (
              <optgroup label="Temas">
                {topics.map((t) => <option key={t.topic_id} value={`topic:${t.topic_id}`}>{t.topic_number}. {t.title}</option>)}
              </optgroup>
            )}
          </select>
        </div>
      )}

      {selected.size > 0 && (
        <div className="sticky top-14 md:top-0 z-10 flex flex-wrap items-center gap-2 rounded-xl bg-secondary-container text-on-secondary-container px-4 py-2.5 shadow-sm">
          <span className="text-sm font-semibold flex-1">{selected.size} seleccionadas</span>
          <button type="button" onClick={() => setShowAssign(true)} className="text-sm font-semibold hover:underline underline-offset-4">
            Clasificar
          </button>
          <button type="button" onClick={handleDeleteSelected} className="text-sm font-semibold text-error hover:underline underline-offset-4">
            Eliminar
          </button>
          <button type="button" onClick={() => setSelected(new Set())} className="text-sm hover:underline underline-offset-4">
            Cancelar
          </button>
        </div>
      )}

      {total === 0 ? (
        <div className="flex flex-col items-center py-16 text-center">
          <span className="material-symbols-outlined text-7xl text-primary/20 mb-4">help_center</span>
          <p className="text-lg font-bold text-on-surface">Tu banco de preguntas está vacío</p>
          <p className="text-sm text-on-surface-variant mt-1 max-w-sm">
            Crea preguntas una a una o importa muchas de golpe pegando un texto con tus tests.
          </p>
        </div>
      ) : visible.length === 0 ? (
        <p className="text-sm text-on-surface-variant text-center py-10">{isFetching ? 'Buscando…' : 'No hay preguntas con ese filtro.'}</p>
      ) : (
        <>
          <button type="button" onClick={toggleAllVisible} className="text-xs font-semibold text-primary hover:underline">
            {allVisibleSelected ? 'Deseleccionar todas' : `Seleccionar las ${visible.length} visibles`}
          </button>
          <div className="space-y-2">
            {visible.map((q) => (
              <QuestionCard
                key={q.id}
                question={q}
                selected={selected.has(Number(q.id))}
                onToggle={() => toggle(Number(q.id))}
                onEdit={() => setEditing(q)}
                onDelete={() => handleDelete(q)}
              />
            ))}
          </div>
          {hasNextPage && (
            <button
              type="button"
              onClick={() => void fetchNextPage()}
              disabled={isFetchingNextPage}
              className="w-full py-2.5 rounded-xl text-sm font-semibold bg-surface-container text-on-surface hover:bg-surface-container-high disabled:opacity-50"
            >
              {isFetchingNextPage ? 'Cargando…' : `Cargar más (${visible.length} de ${matching})`}
            </button>
          )}
        </>
      )}

      {editing && (
        <QuestionEditor
          question={editing === 'new' ? null : editing}
          topics={topics}
          defaultOptions={defaultOptions}
          examId={examId}
          onClose={() => setEditing(null)}
        />
      )}
      {showImport && <ImportModal topics={topics} examId={examId} onClose={() => setShowImport(false)} />}
      {showAssign && (
        <AssignModal
          ids={[...selected]}
          topics={topics}
          onClose={() => setShowAssign(false)}
          onDone={() => { setShowAssign(false); setSelected(new Set()) }}
        />
      )}
    </div>
  )
}
