import { useMemo, useState } from 'react'
import { useTopics } from '../hooks/useTopics'
import { navigate } from '../navigation'
import {
  useAddPlanException,
  useCalendar,
  useCreateDayTest,
  useCreatePlan,
  useDeletePlan,
  usePlanState,
  useRegeneratePlan,
  useRemovePlanException,
  useSetBlockPace,
  useUpdatePlanDay,
  useUpdatePlanSettings,
} from '../hooks/useStudyPlan'
import { DAY_TYPE_STYLE } from '../utils/calendarStyles'
import type { BlockPace, Comfort, DayActivity, DayType, PatternType, PlanDay, StudyPlan, TargetExam } from '../services/studyPlan'

// Calendario de estudio: plan día a día hasta el examen. Lo genera el servidor a partir del temario,
// los tests y el progreso, y se recoloca solo si cambia la fecha del examen o si vas adelantado/atrasado.

const inputClass = 'w-full bg-surface border border-outline-variant rounded-xl px-3 py-2 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors'
const labelClass = 'block text-xs font-semibold text-on-surface-variant mb-1.5'

const TYPE_OPTIONS: { value: Exclude<DayType, 'examen'>; label: string }[] = [
  { value: 'nuevo', label: 'Temas nuevos' },
  { value: 'repaso', label: 'Repaso semanal' },
  { value: 'simulacro_bloque', label: 'Simulacro de bloque' },
  { value: 'repaso_bloque', label: 'Repaso de bloque' },
  { value: 'simulacro_parcial', label: 'Simulacro parcial' },
  { value: 'repaso_fallos', label: 'Repaso de fallos' },
  { value: 'caso_practico', label: 'Caso práctico' },
  { value: 'descanso', label: 'Descanso' },
  { value: 'festivo', label: 'Festivo' },
]

// Estos van solos; los demás se pueden juntar en un mismo día
const REST_TYPES: DayType[] = ['descanso', 'festivo', 'examen']
const BLOCK_TYPES = ['repaso_bloque', 'simulacro_bloque'] as const

const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom']
const WEEKDAYS_LONG = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

const COMFORT_OPTIONS: { value: Comfort; label: string; hint: string }[] = [
  { value: 'auto', label: 'Auto', hint: 'Según tus aciertos en tests y el tiempo que queda' },
  { value: 'comodo', label: 'Cómodo', hint: '2 temas al día' },
  { value: 'normal', label: 'Normal', hint: '1 tema al día' },
  { value: 'dificil', label: 'Se me da mal', hint: '1 tema al día, nunca se acelera' },
]

// ── Fechas (YYYY-MM-DD, sin husos horarios) ──────────────────────────────────

function parseDate(date: string): Date {
  const [y, m, d] = date.split('-').map(Number)
  return new Date(y, m - 1, d)
}

function formatDate(date: Date): string {
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${m}-${d}`
}

function addDays(date: string, days: number): string {
  const d = parseDate(date)
  d.setDate(d.getDate() + days)
  return formatDate(d)
}

function isoWeekday(date: string): number {
  return ((parseDate(date).getDay() + 6) % 7) + 1
}

function longDate(date: string): string {
  const d = parseDate(date)
  return `${WEEKDAYS_LONG[isoWeekday(date) - 1]} ${d.getDate()} de ${MONTHS[d.getMonth()]}`
}

function shortDate(date: string): string {
  const d = parseDate(date)
  return `${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)}`
}

function monthKey(date: string): string {
  return date.slice(0, 7)
}

// Rejilla del mes: de lunes a domingo, completando semanas
function monthGrid(month: string): { from: string; to: string; dates: string[] } {
  const first = `${month}-01`
  const start = addDays(first, 1 - isoWeekday(first))
  const firstDate = parseDate(first)
  const last = formatDate(new Date(firstDate.getFullYear(), firstDate.getMonth() + 1, 0))
  const end = addDays(last, 7 - isoWeekday(last))
  const dates: string[] = []
  for (let d = start; d <= end; d = addDays(d, 1)) dates.push(d)
  return { from: start, to: end, dates }
}

function shiftMonth(month: string, delta: number): string {
  const d = parseDate(`${month}-01`)
  return formatDate(new Date(d.getFullYear(), d.getMonth() + delta, 1)).slice(0, 7)
}

function monthTitle(month: string): string {
  const d = parseDate(`${month}-01`)
  const name = MONTHS[d.getMonth()]
  return `${name.charAt(0).toUpperCase()}${name.slice(1)} ${d.getFullYear()}`
}

function readDateParam(): string | null {
  const value = new URLSearchParams(window.location.search).get('date')
  return value && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null
}

function ErrorBox({ error }: { error: Error | null }) {
  if (!error) return null
  return <div className="text-sm text-error bg-error/10 border border-error/20 rounded-xl px-4 py-3">{error.message}</div>
}

function StatTile({ value, label, tone }: { value: string; label: string; tone?: 'good' | 'bad' }) {
  const color = tone === 'good' ? 'text-emerald-700 dark:text-emerald-400' : tone === 'bad' ? 'text-error' : 'text-on-surface'
  return (
    <div className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl px-4 py-3">
      <p className={`text-xl font-extrabold font-headline ${color}`}>{value}</p>
      <p className="text-xs text-on-surface-variant mt-0.5">{label}</p>
    </div>
  )
}

// ── Sin plan: crear el calendario ────────────────────────────────────────────

function SetupCard({ target, today }: { target: TargetExam | null; today: string }) {
  const create = useCreatePlan()
  const [start, setStart] = useState(addDays(today, 1))
  const [fromScratch, setFromScratch] = useState(false)

  if (!target) {
    return (
      <div className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-6 text-center">
        <span className="material-symbols-outlined text-5xl text-primary/30">event_busy</span>
        <p className="font-bold text-on-surface mt-2">Falta la fecha del examen</p>
        <p className="text-sm text-on-surface-variant mt-1 max-w-md mx-auto">
          El calendario se reparte desde mañana hasta el día del examen. Pon la fecha de tu próxima prueba en Mi proceso y vuelve aquí.
        </p>
        <button type="button" onClick={() => navigate('/oposicion')}
          className="mt-4 signature-gradient text-on-primary font-bold px-5 py-2.5 rounded-xl text-sm">
          Ir a Mi proceso
        </button>
      </div>
    )
  }

  return (
    <form
      onSubmit={(e) => { e.preventDefault(); create.mutate({ start_date: start, start_from_scratch: fromScratch }) }}
      className="bg-surface-container-lowest border border-primary/30 rounded-2xl p-6 space-y-5"
    >
      <div>
        <h2 className="font-headline font-bold text-on-surface text-lg">Crea tu calendario de estudio</h2>
        <p className="text-sm text-on-surface-variant mt-1">
          Reparte tus temas pendientes hasta <strong>{target.name}</strong> ({longDate(target.exam_date)}), con repasos
          semanales, simulacros de bloque, una fase final de consolidación y descanso antes del examen. Si cambias la fecha
          en Mi proceso o vas más rápido o más lento, se recoloca solo.
        </p>
      </div>
      <ErrorBox error={create.error} />
      <div className="grid sm:grid-cols-2 gap-4">
        <div>
          <label className={labelClass}>Empezar el</label>
          <input type="date" value={start} min={today} max={addDays(target.exam_date, -1)} onChange={(e) => setStart(e.target.value)} className={inputClass} required />
        </div>
      </div>
      <label className="flex items-start gap-3 cursor-pointer">
        <input type="checkbox" checked={fromScratch} onChange={(e) => setFromScratch(e.target.checked)} className="mt-1 accent-primary" />
        <span className="text-sm text-on-surface">
          <strong>Empezar de cero</strong>
          <span className="block text-on-surface-variant">Todos los temas cuentan como nuevos, aunque ya los hayas estudiado antes. Si no, los temas empezados o dominados no se vuelven a planificar.</span>
        </span>
      </label>
      <button type="submit" disabled={create.isPending}
        className="signature-gradient text-on-primary font-bold px-5 py-2.5 rounded-xl text-sm disabled:opacity-60">
        {create.isPending ? 'Generando…' : 'Generar calendario'}
      </button>
    </form>
  )
}

// ── Celda del mes ────────────────────────────────────────────────────────────

function DayCell({ date, day, inMonth, isToday, selected, onSelect }: {
  date: string
  day: PlanDay | undefined
  inMonth: boolean
  isToday: boolean
  selected: boolean
  onSelect: () => void
}) {
  const style = day ? DAY_TYPE_STYLE[day.type] : null
  const numbers = day?.topics.filter((t) => day.type === 'nuevo' || t.role === 'nuevo').map((t) => `T${t.number}`) ?? []
  const done = day?.status === 'done'
  const missed = day?.status === 'missed'

  return (
    <button
      type="button"
      onClick={onSelect}
      disabled={!day}
      className={`relative min-h-[4.5rem] sm:min-h-[6rem] rounded-xl border p-1.5 sm:p-2 text-left flex flex-col gap-0.5 transition-all
        ${style ? style.cell : 'bg-transparent border-transparent text-outline-variant'}
        ${inMonth ? '' : 'opacity-40'}
        ${selected ? 'ring-2 ring-primary ring-offset-1' : ''}
        ${day ? 'hover:brightness-95 active:scale-[0.98] cursor-pointer' : 'cursor-default'}`}
    >
      <div className="flex items-center justify-between gap-1">
        <span className={`text-xs font-bold ${isToday ? 'bg-primary text-on-primary rounded-full w-6 h-6 flex items-center justify-center' : ''}`}>
          {parseDate(date).getDate()}
        </span>
        {done && <span className="material-symbols-outlined text-base text-emerald-600 dark:text-emerald-400" title="Hecho">check_circle</span>}
        {missed && <span className="material-symbols-outlined text-base text-error" title="Sin hacer">error</span>}
        {day?.is_locked && !done && !missed && <span className="material-symbols-outlined text-sm opacity-60" title="Editado a mano">push_pin</span>}
      </div>
      {style && day && (
        <>
          {day.types.map((t) => (
            <span key={t} className="hidden sm:flex items-center gap-1 text-[11px] font-semibold leading-tight">
              <span className="material-symbols-outlined text-sm">{DAY_TYPE_STYLE[t].icon}</span>
              {t === 'repaso' && day.phase === 'taper' ? 'Ligero' : DAY_TYPE_STYLE[t].short}
            </span>
          ))}
          <span className="sm:hidden flex flex-wrap gap-0.5">
            {day.types.map((t) => <span key={t} className={`w-2 h-2 rounded-full ${DAY_TYPE_STYLE[t].dot}`} />)}
          </span>
          {numbers.length > 0 && (
            <span className="text-[11px] font-medium leading-tight opacity-80 truncate">{numbers.join(' · ')}</span>
          )}
          {day.types.length === 1 && numbers.length === 0 && day.blocks.length > 0 && day.type !== 'nuevo' && (
            <span className="hidden sm:block text-[11px] leading-tight opacity-70 truncate">{day.blocks.map((b) => b.name).join(', ')}</span>
          )}
          {day.types.length === 1 && day.question_count && ['simulacro_bloque', 'simulacro_parcial', 'repaso_bloque', 'repaso_fallos'].includes(day.type) && (
            <span className="hidden sm:block text-[11px] leading-tight opacity-70">{day.question_count} preg.</span>
          )}
          {day.holiday && <span className="hidden sm:block text-[11px] leading-tight opacity-70 truncate">{day.holiday}</span>}
        </>
      )}
    </button>
  )
}

// ── Panel del día ────────────────────────────────────────────────────────────

const STATUS_LABEL: Record<PlanDay['status'], string> = {
  done: 'Hecho',
  pending: 'Pendiente',
  missed: 'Sin hacer',
  upcoming: 'Próximo',
  rest: 'Descanso',
  exam: 'Examen',
  skipped: 'Saltado',
}

function DayPanel({ day, today, examDate, onClose }: { day: PlanDay; today: string; examDate: string | null; onClose: () => void }) {
  const update = useUpdatePlanDay()
  const createTest = useCreateDayTest()
  const [note, setNote] = useState(day.note ?? '')
  const [editing, setEditing] = useState(false)
  const [moveTo, setMoveTo] = useState('')
  const [addId, setAddId] = useState('')
  const { data: topicsData } = useTopics()
  const style = DAY_TYPE_STYLE[day.type]
  const isPast = day.date < today
  const isRest = day.type === 'descanso' || day.type === 'festivo'
  const several = day.activities.length > 1

  const change = (changes: Parameters<typeof update.mutate>[0]['changes']) => update.mutate({ date: day.date, changes })

  function startTest(activity: DayActivity) {
    if (activity.test?.test_attempt_id && !activity.done) {
      navigate(`/tests?open=${activity.test.test_attempt_id}`)
      return
    }
    createTest.mutate({ date: day.date, type: activity.type }, { onSuccess: (test) => navigate(`/tests?open=${test.test_id}`) })
  }

  // Descanso y festivo sustituyen a todo; los demás se suman o se quitan
  function toggleType(type: DayType) {
    if (REST_TYPES.includes(type)) {
      if (day.type !== type) change({ types: [type] })
      return
    }
    const study = day.types.filter((t) => !REST_TYPES.includes(t))
    const types = study.includes(type) ? study.filter((t) => t !== type) : [...study, type]
    if (types.length > 0) change({ types })
  }

  // Bloques del temario, para elegir de cuál es el repaso o el simulacro
  const blocks = new Map((topicsData?.topics ?? []).flatMap((t) => t.category_id === null || t.category_id === undefined ? [] : [[Number(t.category_id), t.category ?? '']]))

  const newTopics = day.topics.filter((t) => t.role === 'nuevo')
  // Un día puede tener temas nuevos y de repaso
  const mixed = newTopics.length > 0 && newTopics.length < day.topics.length
  const takesTopics = !isRest && day.type !== 'examen'
  // Los temas de un simulacro de bloque son los suyos: no se quitan de uno en uno
  const editsTopics = day.type === 'nuevo' || day.type === 'repaso' || day.type === 'repaso_bloque'

  return (
    <div className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-5 space-y-5">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs font-semibold text-on-surface-variant uppercase tracking-wider">{longDate(day.date)}{day.is_today ? ' · hoy' : ''}</p>
          <h2 className="font-headline font-bold text-on-surface text-xl flex items-center gap-2 mt-1">
            <span className={`material-symbols-outlined text-xl rounded-lg p-1 ${style.cell}`}>{style.icon}</span>
            {day.label}
          </h2>
          <p className="text-xs text-on-surface-variant mt-1">
            {STATUS_LABEL[day.status]}
            {day.status_source === 'manual' && day.status !== 'rest' ? ' (a mano)' : ''}
            {day.phase === 'consolidacion' ? ' · fase final' : day.phase === 'taper' ? ' · últimos días' : ''}
            {day.is_locked ? ' · editado a mano' : ''}
            {!several && day.question_count ? ` · ${day.question_count} preguntas` : ''}
          </p>
          {day.holiday && <p className="text-sm text-on-surface-variant mt-1">{day.holiday}</p>}
        </div>
        <button type="button" onClick={onClose} className="text-outline hover:text-on-surface lg:hidden" aria-label="Cerrar">
          <span className="material-symbols-outlined">close</span>
        </button>
      </div>

      <ErrorBox error={update.error ?? createTest.error} />

      {several && (
        <div>
          <p className={labelClass}>Qué toca</p>
          <ul className="space-y-1.5">
            {day.activities.map((a) => (
              <li key={a.type} className="flex items-start gap-2 text-sm">
                <span className={`material-symbols-outlined text-base rounded-md border p-0.5 ${DAY_TYPE_STYLE[a.type].cell}`}>{DAY_TYPE_STYLE[a.type].icon}</span>
                <span className="flex-1 pt-0.5">
                  <span className="font-semibold text-on-surface">{a.label}</span>
                  {(a.type !== 'nuevo' && a.blocks.length > 0 || a.question_count) && (
                    <span className="block text-xs text-on-surface-variant">
                      {[a.type === 'nuevo' ? null : a.blocks.map((b) => b.name).join(', '), a.question_count ? `${a.question_count} preguntas` : null].filter(Boolean).join(' · ')}
                    </span>
                  )}
                </span>
                {a.done && <span className="material-symbols-outlined text-base mt-0.5 text-emerald-600 dark:text-emerald-400" title="Hecho">check_circle</span>}
              </li>
            ))}
          </ul>
        </div>
      )}

      {!several && day.blocks.length > 0 && day.type !== 'nuevo' && (
        <div className="flex flex-wrap gap-1.5">
          {day.blocks.map((b) => (
            <span key={b.block_id} className="px-2.5 py-1 rounded-full bg-secondary-container text-on-secondary-container text-xs font-semibold">{b.name}</span>
          ))}
        </div>
      )}

      {day.topics.length > 0 && (
        <div>
          <p className={labelClass}>{day.type === 'nuevo' ? 'Temas' : 'Temas a repasar'}</p>
          <ul className="space-y-1.5">
            {day.topics.map((t) => (
              <li key={t.topic_id} className="flex items-start gap-2 text-sm">
                <span className={`material-symbols-outlined text-base mt-0.5 ${t.studied ? 'text-emerald-600 dark:text-emerald-400' : 'text-outline-variant'}`}>
                  {t.studied ? 'check_circle' : 'radio_button_unchecked'}
                </span>
                <span className="flex-1">
                  <span className="font-semibold text-on-surface">T{t.number}. {t.title}</span>
                  {(mixed || t.block) && (
                    <span className="block text-xs text-on-surface-variant">{[mixed ? (t.role === 'nuevo' ? 'Nuevo' : 'Repaso') : null, t.block].filter(Boolean).join(' · ')}</span>
                  )}
                </span>
                {editing && editsTopics && (
                  <button type="button" onClick={() => change({ remove_topic_ids: [t.topic_id] })} disabled={update.isPending}
                    aria-label={`Quitar el tema ${t.number} de este día`} title="Quitar de este día" className="flex p-1 text-on-surface-variant hover:text-on-surface disabled:opacity-50">
                    <span className="material-symbols-outlined text-base">close</span>
                  </button>
                )}
              </li>
            ))}
          </ul>
          {editsTopics && day.is_today && (
            <button type="button" onClick={() => navigate('/dashboard')} className="mt-2 text-xs font-semibold text-primary hover:underline">
              Ir a la sesión de hoy →
            </button>
          )}
        </div>
      )}

      {day.checklist.length > 0 && !isRest && (
        <div>
          <p className={labelClass}>Checklist</p>
          <ul className="space-y-1">
            {day.checklist.map((item, i) => (
              <li key={item.key}>
                {several && item.type !== day.checklist[i - 1]?.type && (
                  <p className={`text-xs font-bold text-on-surface ${i > 0 ? 'mt-3' : ''}`}>{day.activities.find((a) => a.type === item.type)?.label}</p>
                )}
                <label className="flex items-start gap-2.5 text-sm cursor-pointer py-0.5">
                  <input
                    type="checkbox"
                    checked={item.done}
                    disabled={update.isPending}
                    onChange={(e) => change({ checklist: { [item.key]: e.target.checked } })}
                    className="mt-0.5 accent-primary"
                  />
                  <span className={item.done ? 'line-through text-outline' : 'text-on-surface'}>{item.label}</span>
                </label>
              </li>
            ))}
          </ul>
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {day.activities.map((a) => a.test && (
          <button key={a.type} type="button" onClick={() => startTest(a)} disabled={createTest.isPending}
            className="signature-gradient text-on-primary font-bold px-4 py-2.5 rounded-xl text-sm flex items-center gap-1.5 disabled:opacity-60">
            <span className="material-symbols-outlined text-base">play_arrow</span>
            {createTest.isPending && createTest.variables?.type === a.type ? 'Preparando…'
              : `${a.test.test_attempt_id && !a.done ? 'Continuar test' : several ? 'Test' : 'Hacer el test'}${several ? `: ${a.label.toLowerCase()}` : ''}${a.test.test_attempt_id && !a.done ? '' : ` (${a.test.params.question_count})`}`}
          </button>
        ))}
        {day.types.includes('caso_practico') && (
          <button type="button" onClick={() => navigate('/practica')}
            className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container-high text-on-surface hover:bg-surface-container-highest flex items-center gap-1.5">
            <span className="material-symbols-outlined text-base">cases</span>
            Ir a Práctica
          </button>
        )}
        {!isRest && day.type !== 'examen' && (
          day.status === 'done' && day.status_source === 'manual' ? (
            <button type="button" onClick={() => change({ status: 'auto' })} disabled={update.isPending}
              className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container-high text-on-surface hover:bg-surface-container-highest">
              Desmarcar
            </button>
          ) : day.status !== 'done' && (
            <button type="button" onClick={() => change({ status: 'done' })} disabled={update.isPending}
              className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-emerald-600 text-white hover:bg-emerald-700 dark:bg-emerald-500 dark:text-emerald-950 dark:hover:bg-emerald-400 flex items-center gap-1.5">
              <span className="material-symbols-outlined text-base">check</span>
              Marcar como hecho
            </button>
          )
        )}
      </div>

      <div>
        <label className={labelClass}>Nota</label>
        <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={500} className={inputClass}
          placeholder="Lo que quieras recordar de este día" />
        {note !== (day.note ?? '') && (
          <button type="button" onClick={() => change({ note })} className="mt-1.5 text-xs font-semibold text-primary hover:underline">Guardar nota</button>
        )}
      </div>

      {!isPast && day.type !== 'examen' && (
        <div className="border-t border-outline-variant/40 pt-4">
          {!editing ? (
            <div className="flex flex-wrap gap-3">
              <button type="button" onClick={() => setEditing(true)} className="text-sm font-semibold text-primary hover:underline flex items-center gap-1">
                <span className="material-symbols-outlined text-base">edit_calendar</span>
                Cambiar este día
              </button>
              {day.is_locked && (
                <button type="button" onClick={() => change({ reset: true })} disabled={update.isPending}
                  className="text-sm font-semibold text-on-surface-variant hover:underline flex items-center gap-1">
                  <span className="material-symbols-outlined text-base">restart_alt</span>
                  Devolver al plan automático
                </button>
              )}
            </div>
          ) : (
            <div className="space-y-4">
              <p className="text-xs text-on-surface-variant">Los cambios dejan el día fijo: el resto del plan se recoloca alrededor.</p>
              <fieldset disabled={update.isPending}>
                <legend className={labelClass}>Qué toca este día</legend>
                <div className="flex flex-wrap gap-1.5">
                  {TYPE_OPTIONS.map((o) => {
                    const active = day.types.includes(o.value)
                    // Siempre tiene que quedar algo
                    const last = active && day.types.length === 1
                    return (
                      <button key={o.value} type="button" aria-pressed={active} aria-disabled={last} onClick={() => { if (!last) toggleType(o.value) }}
                        className={`inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-xs font-semibold transition-all disabled:opacity-60 ${
                          active ? `${DAY_TYPE_STYLE[o.value].cell} ring-1 ring-current` : 'bg-surface border-outline-variant text-on-surface-variant hover:bg-surface-container'
                        }`}>
                        <span className="material-symbols-outlined text-sm">{active ? 'check' : DAY_TYPE_STYLE[o.value].icon}</span>
                        {o.label}
                      </button>
                    )
                  })}
                </div>
                <p className="mt-1.5 text-xs text-on-surface-variant">Marca todo lo que quieras hacer ese día. Descanso y festivo van solos.</p>
              </fieldset>
              {BLOCK_TYPES.filter((t) => day.types.includes(t) && blocks.size > 0).map((t) => {
                const current = day.activities.find((a) => a.type === t)?.blocks ?? []
                return (
                  <div key={t}>
                    <label className={labelClass} htmlFor={`day-${t}`}>{t === 'repaso_bloque' ? 'Bloque que repasas' : 'Bloque del simulacro'}</label>
                    <select id={`day-${t}`} value={current.length === 1 ? current[0].block_id : ''} disabled={update.isPending} className={inputClass}
                      onChange={(e) => change({ blocks: { [t]: [Number(e.target.value)] } })}>
                      {current.length !== 1 && <option value="" disabled>{current.length === 0 ? 'Elegir bloque…' : current.map((b) => b.name).join(', ')}</option>}
                      {[...blocks].map(([id, name]) => <option key={id} value={id}>{name}</option>)}
                    </select>
                  </div>
                )
              })}
              {takesTopics && (
                <div>
                  <label className={labelClass} htmlFor="day-add-topic">Añadir un tema</label>
                  <select id="day-add-topic" value={addId} onChange={(e) => setAddId(e.target.value)} className={inputClass} disabled={update.isPending}>
                    <option value="">Elegir tema…</option>
                    {(topicsData?.topics ?? []).map((t) => <option key={t.topic_id} value={t.topic_id}>{t.topic_number}. {t.title}</option>)}
                  </select>
                  <div className="flex gap-2 mt-2">
                    {([['add_new_topic_ids', 'Como nuevo'], ['add_review_topic_ids', 'Como repaso']] as const).map(([key, label]) => (
                      <button key={key} type="button" disabled={!addId || update.isPending}
                        onClick={() => { change({ [key]: [Number(addId)] }); setAddId('') }}
                        className="flex-1 py-2 rounded-xl text-sm font-semibold bg-primary text-on-primary disabled:opacity-50">
                        {label}
                      </button>
                    ))}
                  </div>
                  <p className="mt-1.5 text-xs text-on-surface-variant">Un día puede tener temas nuevos y de repaso. Si el tema ya está, cambia de uno a otro.</p>
                </div>
              )}
              {newTopics.length > 0 && (
                <div>
                  <label className={labelClass}>Mover {newTopics.length === 1 ? 'el tema' : 'los temas'} a otro día</label>
                  <div className="flex gap-2">
                    <input type="date" value={moveTo} min={today} max={examDate ? addDays(examDate, -1) : undefined}
                      onChange={(e) => setMoveTo(e.target.value)} className={inputClass} />
                    <button type="button" disabled={!moveTo || update.isPending}
                      onClick={() => change({ move_to: moveTo, move_topic_ids: newTopics.map((t) => t.topic_id) })}
                      className="px-4 rounded-xl text-sm font-semibold bg-primary text-on-primary disabled:opacity-50">
                      Mover
                    </button>
                  </div>
                </div>
              )}
              {!isRest && (
                <button type="button" onClick={() => change({ status: 'skipped' })} disabled={update.isPending}
                  className="text-sm font-semibold text-on-surface-variant hover:underline">
                  Marcar como saltado
                </button>
              )}
              <button type="button" onClick={() => setEditing(false)} className="block text-sm font-semibold text-on-surface-variant hover:underline">Cerrar</button>
            </div>
          )}
        </div>
      )}
    </div>
  )
}

// ── Ajustes ──────────────────────────────────────────────────────────────────

function PaceRow({ pace }: { pace: BlockPace }) {
  const setPace = useSetBlockPace()
  if (pace.block_id === null) return null
  const blockId = pace.block_id

  return (
    <div className="py-3 border-b border-outline-variant/30 last:border-0">
      <div className="flex items-baseline justify-between gap-2">
        <p className="text-sm font-semibold text-on-surface">{pace.block}</p>
        <p className="text-xs text-on-surface-variant shrink-0">
          {pace.topics_per_day} tema{pace.topics_per_day > 1 ? 's' : ''}/día · {pace.pending}/{pace.total} pendientes
        </p>
      </div>
      <p className="text-xs text-on-surface-variant mt-0.5">
        {pace.source === 'manual' && 'Ritmo fijado a mano'}
        {pace.source === 'tests' && `Auto: ${pace.accuracy}% de aciertos en tests`}
        {pace.source === 'auto' && 'Auto: aún sin datos de tests'}
        {pace.source === 'usuario' && 'Elegido por ti'}
        {pace.adjusted && ' · acelerado para que quepa el temario'}
      </p>
      <div className="flex flex-wrap gap-1.5 mt-2">
        {COMFORT_OPTIONS.map((o) => (
          <button key={o.value} type="button" title={o.hint} disabled={setPace.isPending}
            onClick={() => setPace.mutate({ blockId, comfort: o.value })}
            className={`px-2.5 py-1 rounded-lg text-xs font-semibold transition-all ${
              pace.comfort === o.value && pace.manual_pace === null ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
            }`}>
            {o.label}
          </button>
        ))}
        <select
          value={pace.manual_pace ?? ''}
          disabled={setPace.isPending}
          onChange={(e) => setPace.mutate({ blockId, topics_per_day: e.target.value === '' ? null : Number(e.target.value) })}
          className="bg-surface-container text-on-surface-variant rounded-lg text-xs font-semibold px-2 py-1"
        >
          <option value="">Temas/día: auto</option>
          {[1, 2, 3].map((n) => <option key={n} value={n}>{n} al día (fijo)</option>)}
        </select>
      </div>
      <ErrorBox error={setPace.error} />
    </div>
  )
}

function SettingsPanel({ plan, today }: { plan: StudyPlan; today: string }) {
  const update = useUpdatePlanSettings()
  const addException = useAddPlanException()
  const removeException = useRemovePlanException()
  const deletePlan = useDeletePlan()
  const [startDate, setStartDate] = useState(plan.start_date)
  const [exDate, setExDate] = useState('')
  const [exUntil, setExUntil] = useState('')
  const [exType, setExType] = useState<'festivo' | 'descanso'>('festivo')
  const [exReason, setExReason] = useState('')
  const s = plan.settings

  const save = (settings: Partial<typeof s>) => update.mutate({ settings })

  return (
    <div className="space-y-6">
      <section className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-5 space-y-4">
        <h3 className="font-headline font-bold text-on-surface">Semana tipo</h3>
        <ErrorBox error={update.error} />
        <div className="grid grid-cols-7 gap-1.5">
          {WEEKDAYS.map((label, i) => {
            const key = String(i + 1)
            return (
              <div key={key}>
                <p className="text-[11px] font-semibold text-on-surface-variant text-center mb-1">{label}</p>
                <select value={s.weekly_pattern[key]} disabled={update.isPending}
                  onChange={(e) => save({ weekly_pattern: { ...s.weekly_pattern, [key]: e.target.value as PatternType } })}
                  className="w-full bg-surface border border-outline-variant rounded-lg text-[11px] px-0.5 py-1.5">
                  <option value="nuevo">Nuevo</option>
                  <option value="repaso">Repaso</option>
                  <option value="descanso">Descanso</option>
                </select>
              </div>
            )
          })}
        </div>
        <p className="text-xs text-on-surface-variant">Los días de repaso se convierten en simulacro del bloque cuando terminas uno, y en simulacros parciales en la fase final.</p>

        <div className="grid sm:grid-cols-2 gap-4">
          <div>
            <label className={labelClass}>Fecha de inicio</label>
            <div className="flex gap-2">
              <input type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} className={inputClass} />
              {startDate !== plan.start_date && (
                <button type="button" onClick={() => update.mutate({ start_date: startDate })} className="px-3 rounded-xl text-sm font-semibold bg-primary text-on-primary">Guardar</button>
              )}
            </div>
          </div>
          <div>
            <label className={labelClass}>Días de bajada antes del examen</label>
            <select value={s.taper_days} onChange={(e) => save({ taper_days: Number(e.target.value) })} className={inputClass}>
              {[0, 1, 2, 3, 4, 5, 7].map((n) => <option key={n} value={n}>{n === 0 ? 'Ninguno' : `${n} día${n > 1 ? 's' : ''}`}</option>)}
            </select>
          </div>
          <div>
            <label className={labelClass}>Casos prácticos por semana (fase final)</label>
            <select value={s.case_practice_per_week} onChange={(e) => save({ case_practice_per_week: Number(e.target.value) })} className={inputClass}>
              {[0, 1, 2, 3].map((n) => <option key={n} value={n}>{n}</option>)}
            </select>
          </div>
          <div>
            <label className={labelClass}>Simulacros parciales (preguntas)</label>
            <div className="flex items-center gap-2">
              <select value={s.sim_min} onChange={(e) => save({ sim_min: Number(e.target.value) })} className={inputClass}>
                {[20, 30, 40, 50, 60].map((n) => <option key={n} value={n}>{n}</option>)}
              </select>
              <span className="text-sm text-on-surface-variant">→</span>
              <select value={s.sim_max ?? ''} onChange={(e) => save({ sim_max: e.target.value === '' ? null : Number(e.target.value) })} className={inputClass}>
                <option value="">Como el examen</option>
                {[60, 80, 100, 120, 150].map((n) => <option key={n} value={n}>{n}</option>)}
              </select>
            </div>
          </div>
        </div>
        <label className="flex items-center gap-2.5 text-sm cursor-pointer">
          <input type="checkbox" checked={s.national_holidays} onChange={(e) => save({ national_holidays: e.target.checked })} className="accent-primary" />
          Festivos nacionales como descanso
        </label>
        <label className="flex items-start gap-2.5 text-sm cursor-pointer">
          <input type="checkbox" checked={s.start_from_scratch} onChange={(e) => save({ start_from_scratch: e.target.checked })} className="mt-0.5 accent-primary" />
          <span>
            Empezar de cero
            <span className="block text-xs text-on-surface-variant">Solo cuenta lo que estudies desde que empieza el plan.</span>
          </span>
        </label>
      </section>

      <section className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-5">
        <h3 className="font-headline font-bold text-on-surface">Ritmo por bloque</h3>
        <p className="text-xs text-on-surface-variant mt-1">
          En Auto, el plan pone 2 temas al día en los bloques en los que aciertas mucho en los tests y 1 en el resto,
          y acelera los más ligeros si el temario no cabe antes del examen.
        </p>
        <div className="mt-2">
          {plan.paces.filter((p) => p.block_id !== null).map((p) => <PaceRow key={p.block_id} pace={p} />)}
        </div>
      </section>

      <section className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-5 space-y-4">
        <h3 className="font-headline font-bold text-on-surface">Festivos y días libres</h3>
        <ErrorBox error={addException.error ?? removeException.error} />
        {plan.exceptions.length > 0 && (
          <ul className="space-y-1.5">
            {plan.exceptions.map((e) => (
              <li key={e.date} className="flex items-center justify-between gap-2 text-sm">
                <span>
                  <span className="font-semibold">{shortDate(e.date)}</span> · {e.type === 'festivo' ? 'Festivo' : 'Descanso'}{e.reason ? ` · ${e.reason}` : ''}
                </span>
                <button type="button" onClick={() => removeException.mutate(e.date)} className="text-outline hover:text-error" aria-label="Quitar">
                  <span className="material-symbols-outlined text-base">delete</span>
                </button>
              </li>
            ))}
          </ul>
        )}
        <form
          onSubmit={(e) => {
            e.preventDefault()
            addException.mutate(
              { date: exDate, until: exUntil || undefined, type: exType, reason: exReason || undefined },
              { onSuccess: () => { setExDate(''); setExUntil(''); setExReason('') } },
            )
          }}
          className="grid sm:grid-cols-2 gap-3"
        >
          <div>
            <label className={labelClass}>Desde</label>
            <input type="date" required value={exDate} min={today} onChange={(e) => setExDate(e.target.value)} className={inputClass} />
          </div>
          <div>
            <label className={labelClass}>Hasta <span className="font-normal">(opcional)</span></label>
            <input type="date" value={exUntil} min={exDate || today} onChange={(e) => setExUntil(e.target.value)} className={inputClass} />
          </div>
          <div>
            <label className={labelClass}>Tipo</label>
            <select value={exType} onChange={(e) => setExType(e.target.value as 'festivo' | 'descanso')} className={inputClass}>
              <option value="festivo">Festivo</option>
              <option value="descanso">Descanso</option>
            </select>
          </div>
          <div>
            <label className={labelClass}>Motivo <span className="font-normal">(opcional)</span></label>
            <input type="text" value={exReason} maxLength={255} onChange={(e) => setExReason(e.target.value)} className={inputClass} placeholder="Ej: fiesta local, viaje" />
          </div>
          <button type="submit" disabled={addException.isPending} className="sm:col-span-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-primary text-on-primary disabled:opacity-60">
            Añadir
          </button>
        </form>
      </section>

      <section className="text-right">
        <button type="button"
          onClick={() => { if (window.confirm('¿Borrar el calendario? Se perderán los días marcados y los cambios hechos a mano.')) deletePlan.mutate() }}
          className="text-sm font-semibold text-error hover:underline">
          Borrar el calendario
        </button>
      </section>
    </div>
  )
}

// ── Página ───────────────────────────────────────────────────────────────────

export function StudyCalendar() {
  const { data: state, isLoading, error } = usePlanState()
  const regenerate = useRegeneratePlan()
  const [month, setMonth] = useState<string | null>(() => {
    const d = readDateParam()
    return d ? monthKey(d) : null
  })
  const [selected, setSelected] = useState<string | null>(readDateParam)
  const [showSettings, setShowSettings] = useState(false)

  const today = state?.today ?? formatDate(new Date())
  const plan = state?.plan ?? null
  const currentMonth = month ?? monthKey(plan && plan.start_date > today ? plan.start_date : today)
  const grid = useMemo(() => monthGrid(currentMonth), [currentMonth])
  const { data: calendar, error: calendarError } = useCalendar(grid.from, grid.to, plan !== null)
  const days = useMemo(() => new Map((calendar?.days ?? []).map((d) => [d.date, d])), [calendar])

  // Abrir hoy (o el primer día del plan) si no viene una fecha en la URL
  const selectedDate = selected ?? (plan ? (plan.start_date > today ? plan.start_date : today) : null)
  const selectedDay = selectedDate ? days.get(selectedDate) : undefined

  function select(date: string) {
    setSelected(date)
    const url = new URL(window.location.href)
    url.searchParams.set('date', date)
    window.history.replaceState({}, '', url)
  }

  if (isLoading) {
    return <div className="max-w-6xl mx-auto px-6 py-8 text-sm text-outline">Cargando...</div>
  }

  if (error || !state) {
    return <div className="max-w-6xl mx-auto px-6 py-8"><ErrorBox error={error ?? new Error('No se ha podido cargar el calendario')} /></div>
  }

  const summary = plan?.summary
  const delta = summary?.delta ?? 0
  const temarioPct = summary && summary.topics_total > 0 ? Math.round((summary.topics_covered / summary.topics_total) * 100) : 0

  return (
    <div className="max-w-6xl mx-auto px-4 sm:px-6 py-8">
      <div className="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
          <h1 className="text-3xl font-extrabold font-headline text-on-surface tracking-tight">Calendario</h1>
          <p className="text-sm text-on-surface-variant mt-1">
            {plan?.exam
              ? <>{plan.exam.name} · {longDate(plan.exam.exam_date)}{summary?.days_to_exam !== null && summary?.days_to_exam !== undefined ? ` · faltan ${summary.days_to_exam} días` : ''}</>
              : 'Tu plan de estudio día a día hasta el examen'}
          </p>
        </div>
        {plan && (
          <div className="flex gap-2">
            <button type="button" onClick={() => regenerate.mutate('Recalculado a mano')} disabled={regenerate.isPending}
              title="Vuelve a repartir de hoy en adelante, respetando los días que has cambiado a mano"
              className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-surface-container-high text-on-surface hover:bg-surface-container-highest flex items-center gap-1.5 disabled:opacity-60">
              <span className={`material-symbols-outlined text-base ${regenerate.isPending ? 'animate-spin' : ''}`}>autorenew</span>
              Recalcular
            </button>
            <button type="button" onClick={() => setShowSettings((v) => !v)}
              className={`px-4 py-2.5 rounded-xl text-sm font-semibold flex items-center gap-1.5 ${showSettings ? 'bg-primary text-on-primary' : 'bg-surface-container-high text-on-surface hover:bg-surface-container-highest'}`}>
              <span className="material-symbols-outlined text-base">tune</span>
              Ajustes
            </button>
          </div>
        )}
      </div>

      {!plan && <SetupCard target={state.target_exam} today={today} />}

      {plan && summary && (
        <>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
            <StatTile value={`${summary.topics_covered}/${summary.topics_total}`} label={`temas vistos (${temarioPct}%)`} />
            <StatTile
              value={delta === 0 ? 'Al día' : delta > 0 ? `+${delta}` : String(delta)}
              label={delta === 0 ? 'según lo previsto' : delta > 0 ? 'temas adelantado' : 'temas atrasado'}
              tone={delta > 0 ? 'good' : delta < 0 ? 'bad' : undefined}
            />
            <StatTile value={`${summary.study_days_done}/${summary.study_days_past}`} label="días de estudio cumplidos" />
            <StatTile value={summary.temario_end_date ? shortDate(summary.temario_end_date) : '—'} label="fin del temario" />
          </div>
          {plan.pace.compliance !== null && (
            <p className="text-xs text-on-surface-variant mb-4">
              Tu ritmo real: {plan.pace.studied} de {plan.pace.planned} temas nuevos previstos en las últimas 4 semanas ({plan.pace.compliance} %)
              {plan.pace.projected_end_date && `. Así acabarías el temario el ${shortDate(plan.pace.projected_end_date)}`}.
            </p>
          )}

          {[...plan.warnings, ...(regenerate.error ? [regenerate.error.message] : []), ...(calendarError ? [calendarError.message] : [])].map((w) => (
            <div key={w} className="text-sm text-tertiary bg-tertiary/10 border border-tertiary/20 rounded-xl px-4 py-3 mb-3 flex gap-2">
              <span className="material-symbols-outlined text-base">warning</span>{w}
            </div>
          ))}
          {plan.last_reason && plan.last_regenerated_at && (
            <p className="text-xs text-outline mb-4">Último ajuste: {plan.last_reason} ({plan.last_regenerated_at.slice(0, 16).replace('T', ' ')})</p>
          )}

          {showSettings ? (
            <SettingsPanel plan={plan} today={today} />
          ) : (
            <div className="grid lg:grid-cols-[1fr_22rem] gap-6 items-start">
              <div>
                <div className="flex items-center justify-between mb-3">
                  <button type="button" onClick={() => setMonth(shiftMonth(currentMonth, -1))} className="p-2 rounded-xl hover:bg-surface-container" aria-label="Mes anterior">
                    <span className="material-symbols-outlined">chevron_left</span>
                  </button>
                  <div className="flex items-center gap-3">
                    <h2 className="font-headline font-bold text-lg text-on-surface">{monthTitle(currentMonth)}</h2>
                    {currentMonth !== monthKey(today) && (
                      <button type="button" onClick={() => { setMonth(monthKey(today)); select(today) }} className="text-xs font-semibold text-primary hover:underline">Hoy</button>
                    )}
                  </div>
                  <button type="button" onClick={() => setMonth(shiftMonth(currentMonth, 1))} className="p-2 rounded-xl hover:bg-surface-container" aria-label="Mes siguiente">
                    <span className="material-symbols-outlined">chevron_right</span>
                  </button>
                </div>
                <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
                  {WEEKDAYS.map((w) => <p key={w} className="text-[11px] font-semibold text-on-surface-variant text-center pb-1">{w}</p>)}
                  {grid.dates.map((date) => (
                    <DayCell
                      key={date}
                      date={date}
                      day={days.get(date)}
                      inMonth={monthKey(date) === currentMonth}
                      isToday={date === today}
                      selected={date === selectedDate}
                      onSelect={() => select(date)}
                    />
                  ))}
                </div>
                <div className="flex flex-wrap gap-x-4 gap-y-1.5 mt-4">
                  {(Object.keys(DAY_TYPE_STYLE) as DayType[]).map((t) => (
                    <span key={t} className="flex items-center gap-1.5 text-xs text-on-surface-variant">
                      <span className={`w-2.5 h-2.5 rounded-full ${DAY_TYPE_STYLE[t].dot}`} />
                      {TYPE_OPTIONS.find((o) => o.value === t)?.label ?? 'Examen'}
                    </span>
                  ))}
                </div>
              </div>

              <div className="lg:sticky lg:top-6">
                {selectedDay ? (
                  <DayPanel key={selectedDay.date} day={selectedDay} today={today} examDate={plan.exam_date} onClose={() => setSelected(null)} />
                ) : (
                  <div className="bg-surface-container-lowest border border-outline-variant/40 rounded-2xl p-5 text-sm text-on-surface-variant">
                    {selectedDate && selectedDate < plan.start_date
                      ? `El plan empieza el ${longDate(plan.start_date).toLowerCase()}.`
                      : 'Elige un día para ver qué toca.'}
                  </div>
                )}
              </div>
            </div>
          )}
        </>
      )}
    </div>
  )
}
