import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import { useExams } from '../hooks/useExams'
import { useAvailableQuestions, useCreateTest } from '../hooks/useTests'
import { hasTest, toNumber } from '../utils/examFormat'
import { openTestInApp } from '../utils/practice'
import type { UserTopic } from '../types'

const DEFAULT_COUNT = 50
const COUNT_PRESETS = [25, 50, 100]

// Test de repaso de un tema: las preguntas más falladas o dejadas en blanco van primero, mezcladas con
// preguntas del tema en general. Se elige el nº de preguntas (50 por defecto) y el tiempo, como en un test normal.
export function ReviewTestModal({ topic, onClose }: { topic: UserTopic; onClose: () => void }) {
  const topicId = Number(topic.topic_id)
  const { data: examsData } = useExams()
  // Prueba tipo test que da la penalización y el tiempo de referencia: la que incluye este tema, o la primera
  const exam = useMemo(() => {
    const testExams = (examsData?.exams ?? []).filter((e) => hasTest(e.type))
    return testExams.find((e) => e.effective_topic_ids.includes(topicId)) ?? testExams[0] ?? null
  }, [examsData, topicId])
  const examQuestions = toNumber(exam?.test_question_count)
  const examDuration = toNumber(exam?.test_duration_minutes)
  const canProportional = (examQuestions ?? 0) > 0 && (examDuration ?? 0) > 0

  const [count, setCount] = useState(String(DEFAULT_COUNT))
  const [timed, setTimed] = useState(true)
  const [proportional, setProportional] = useState(true)
  const [duration, setDuration] = useState('30')
  const { mutate, isPending, error } = useCreateTest()

  // Preguntas que tiene el tema en el banco
  const filter = { mode: 'topics' as const, exam_id: exam?.id, topic_ids: [topicId], category_ids: [], include_untagged: false }
  const { data: available, isLoading: loadingAvailable } = useAvailableQuestions(filter, true)

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape' && !isPending) onClose() }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose, isPending])

  const countNum = parseInt(count, 10)
  const validCount = Number.isInteger(countNum) && countNum > 0
  // Preguntas que tendrá de verdad el test (si el tema tiene menos, se usan las que haya)
  const effectiveCount = validCount ? Math.min(countNum, available ?? countNum) : 0
  const useProportional = proportional && canProportional
  // Misma proporción preguntas/tiempo que el examen real
  const proportionalMinutes = canProportional && effectiveCount > 0
    ? Math.max(1, Math.round((effectiveCount * (examDuration as number)) / (examQuestions as number)))
    : null
  const minutesValue = useProportional ? proportionalMinutes : parseInt(duration, 10)
  const validTime = !timed || (minutesValue ?? 0) > 0
  const noQuestions = available === 0
  const canStart = validCount && validTime && !noQuestions && !isPending

  function handleStart() {
    const minutes = timed ? minutesValue : null
    mutate(
      {
        ...filter,
        question_count: countNum,
        duration_minutes: minutes,
        // El servidor recalcula el tiempo con las preguntas que tiene de verdad el test
        proportional_duration: minutes !== null && useProportional,
        prioritize_failed: true,
      },
      {
        onSuccess: (detail) => {
          onClose()
          openTestInApp(Number(detail.test.id))
        },
      },
    )
  }

  // En un portal sobre <body>: la tarjeta del tema que lo abre se desplaza con transform al pasar el ratón,
  // y un transform en un antepasado convierte "fixed" en relativo a la tarjeta (el modal se encogía y
  // parpadeaba sin dejar pulsar nada). Así, además, los clics y teclas no suben por la tarjeta.
  return createPortal(
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Test de repaso">
      <div className="absolute inset-0 bg-on-surface/30 backdrop-blur-sm" onClick={() => { if (!isPending) onClose() }} />

      <div className="relative bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div className="h-1 signature-gradient" />

        <div className="p-6 sm:p-8 space-y-6">
          <div>
            <p className="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-1">
              Tema {topic.topic_number} · Test de repaso
            </p>
            <h3 className="font-headline text-2xl font-extrabold text-on-surface mb-1">Prepara tu test</h3>
            <p className="text-sm text-on-surface-variant line-clamp-2">{topic.title}</p>
          </div>

          <div className="flex items-start gap-2 bg-surface-container-low rounded-lg px-3 py-2.5">
            <span className="material-symbols-outlined text-primary text-base shrink-0">info</span>
            <p className="text-xs text-on-surface-variant leading-snug">
              Entran primero las preguntas de este tema que más veces has fallado o dejado en blanco, mezcladas con otras del tema en general.
            </p>
          </div>

          <div className="space-y-2">
            <label htmlFor="review-count" className="block text-sm font-semibold text-on-surface">Nº de preguntas</label>
            <div className="flex items-center gap-2 flex-wrap">
              {COUNT_PRESETS.map((n) => {
                const active = count === String(n)
                return (
                  <button
                    key={n}
                    type="button"
                    onClick={() => setCount(String(n))}
                    className={`px-4 py-2 rounded-xl border text-sm font-semibold transition-all active:scale-95 ${
                      active ? 'border-primary bg-primary/5 text-primary' : 'border-outline-variant/60 text-on-surface hover:bg-surface-container-low'
                    }`}
                  >
                    {n}
                  </button>
                )
              })}
              <input
                id="review-count"
                type="number"
                min="1"
                value={count}
                onChange={(e) => setCount(e.target.value)}
                className="w-28 bg-surface border border-outline-variant rounded-xl px-4 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
              />
            </div>
            {loadingAvailable && <p className="text-xs text-on-surface-variant">Calculando preguntas disponibles…</p>}
            {available !== undefined && (
              <p className={`text-xs ${noQuestions ? 'text-error' : 'text-on-surface-variant'}`}>
                {noQuestions
                  ? 'Este tema aún no tiene preguntas en tu banco.'
                  : `${available} ${available === 1 ? 'pregunta disponible' : 'preguntas disponibles'} en este tema${validCount && countNum > available ? ` · se usarán ${available}` : ''}`}
              </p>
            )}
          </div>

          <div className="space-y-2">
            <label className="flex items-center gap-2 text-sm font-semibold text-on-surface cursor-pointer select-none">
              <input type="checkbox" checked={timed} onChange={() => setTimed(!timed)} className="w-4 h-4 accent-primary" />
              Tiempo límite (min)
            </label>
            <input
              type="number"
              min="1"
              aria-label="Minutos"
              value={useProportional ? String(proportionalMinutes ?? '') : duration}
              disabled={!timed}
              readOnly={useProportional}
              onChange={(e) => setDuration(e.target.value)}
              className={`w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary disabled:opacity-40 ${timed && useProportional ? 'opacity-60 cursor-not-allowed' : ''}`}
            />
            {timed && canProportional && (
              <label className="flex items-start gap-2 pt-1 cursor-pointer select-none">
                <input
                  type="checkbox"
                  checked={proportional}
                  onChange={() => {
                    // Al pasar a personalizado se parte del tiempo proporcional calculado
                    if (proportional && proportionalMinutes) setDuration(String(proportionalMinutes))
                    setProportional(!proportional)
                  }}
                  className="mt-0.5 w-4 h-4 accent-primary shrink-0"
                />
                <span className="text-xs text-on-surface-variant leading-snug">
                  Proporcional al examen real ({examQuestions} preg. en {examDuration} min)
                </span>
              </label>
            )}
          </div>

          {error && <p className="text-sm text-error">{error.message}</p>}

          <div className="flex flex-col-reverse sm:flex-row gap-3">
            <button
              type="button"
              onClick={onClose}
              disabled={isPending}
              className="sm:flex-1 py-3 rounded-xl border border-outline-variant text-on-surface font-semibold hover:bg-surface-container-low transition-all active:scale-[0.98] disabled:opacity-50"
            >
              Cancelar
            </button>
            <button
              type="button"
              onClick={handleStart}
              disabled={!canStart}
              className="sm:flex-[2] signature-gradient py-3 rounded-xl text-on-primary font-bold tracking-wide transition-all hover:scale-[1.02] active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none flex items-center justify-center gap-2"
            >
              {isPending ? 'Preparando…' : 'Empezar test'}
              {!isPending && <span className="material-symbols-outlined text-base">play_arrow</span>}
            </button>
          </div>
        </div>
      </div>
    </div>,
    document.body,
  )
}
