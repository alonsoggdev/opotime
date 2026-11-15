import { useMemo } from 'react'
import { useStudyActivity } from '../hooks/useStudySession'

const DAY_MS = 86_400_000
const WEEKS = 53

function key(d: Date) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

// Nivel de intensidad 0-4 según los minutos de ese día
function level(minutes: number) {
  if (minutes <= 0) return 0
  if (minutes < 30) return 1
  if (minutes < 90) return 2
  if (minutes < 180) return 3
  return 4
}

const LEVEL_CLASS = [
  'bg-surface-container-high',
  'bg-primary/25',
  'bg-primary/50',
  'bg-primary/75',
  'bg-primary',
]

function formatMinutes(min: number) {
  const h = Math.floor(min / 60)
  const m = min % 60
  return h > 0 ? `${h} h ${m} min` : `${m} min`
}

// Mapa de calor de estudio del último año, estilo GitHub (semanas en columnas, lunes arriba)
export function StudyHeatmap() {
  const { data, isLoading } = useStudyActivity()

  const model = useMemo(() => {
    const byDay = new Map((data?.days ?? []).map((d) => [d.date, d]))
    const today = new Date()
    today.setHours(0, 0, 0, 0)
    // Lunes de la semana actual
    const mondayOffset = (today.getDay() + 6) % 7
    const firstMonday = new Date(today.getTime() - (mondayOffset + (WEEKS - 1) * 7) * DAY_MS)

    const weeks = Array.from({ length: WEEKS }, (_, w) =>
      Array.from({ length: 7 }, (_, d) => {
        const date = new Date(firstMonday.getTime() + (w * 7 + d) * DAY_MS)
        const future = date.getTime() > today.getTime()
        const entry = byDay.get(key(date))
        return { date, future, minutes: entry?.minutes ?? 0 }
      }),
    )

    const total = (data?.days ?? []).reduce((s, d) => s + d.minutes, 0)
    const activeDays = (data?.days ?? []).filter((d) => d.minutes > 0).length

    // Racha: días seguidos con estudio hasta hoy (si hoy aún no hay, cuenta desde ayer)
    let streak = 0
    const cursor = new Date(today)
    if ((byDay.get(key(cursor))?.minutes ?? 0) === 0) cursor.setDate(cursor.getDate() - 1)
    while ((byDay.get(key(cursor))?.minutes ?? 0) > 0) {
      streak++
      cursor.setDate(cursor.getDate() - 1)
    }

    // Etiquetas de mes en la primera semana de cada mes
    const months = weeks.map((week, i) => {
      const first = week[0].date
      return i === 0 || first.getMonth() !== weeks[i - 1][0].date.getMonth()
        ? first.toLocaleDateString('es-ES', { month: 'short' })
        : ''
    })

    return { weeks, total, activeDays, streak, months }
  }, [data])

  return (
    <section className="bg-surface-container-lowest rounded-xl p-6 mb-6">
      <div className="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
          <h3 className="font-headline font-bold text-on-surface">Tu constancia</h3>
          <p className="text-xs text-on-surface-variant">Tiempo de estudio de los últimos 12 meses</p>
        </div>
        <div className="flex gap-5 text-right">
          <div>
            <p className="text-lg font-black font-headline text-on-surface leading-none">{model.streak}</p>
            <p className="text-[11px] text-on-surface-variant">{model.streak === 1 ? 'día de racha' : 'días de racha'}</p>
          </div>
          <div>
            <p className="text-lg font-black font-headline text-on-surface leading-none">{model.activeDays}</p>
            <p className="text-[11px] text-on-surface-variant">días estudiados</p>
          </div>
          <div>
            <p className="text-lg font-black font-headline text-on-surface leading-none">{Math.round(model.total / 60)} h</p>
            <p className="text-[11px] text-on-surface-variant">en total</p>
          </div>
        </div>
      </div>

      {isLoading ? (
        <div className="h-24 rounded-xl bg-surface-container animate-pulse" />
      ) : (
        <div className="overflow-x-auto pb-1">
          <div className="inline-block min-w-full">
            <div className="flex gap-[3px] mb-1 text-[10px] text-on-surface-variant h-3">
              {model.months.map((m, i) => (
                <span key={i} className="w-3 shrink-0 overflow-visible whitespace-nowrap">{m}</span>
              ))}
            </div>
            <div className="flex gap-[3px]">
              {model.weeks.map((week, wi) => (
                <div key={wi} className="flex flex-col gap-[3px]">
                  {week.map((day, di) => (
                    <div
                      key={di}
                      title={day.future ? undefined : `${day.date.toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' })}: ${day.minutes > 0 ? formatMinutes(day.minutes) : 'sin estudio'}`}
                      className={`w-3 h-3 rounded-[3px] ${day.future ? 'opacity-0' : LEVEL_CLASS[level(day.minutes)]}`}
                    />
                  ))}
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      <div className="flex items-center justify-end gap-1.5 mt-3 text-[10px] text-on-surface-variant">
        Menos
        {LEVEL_CLASS.map((c, i) => <span key={i} className={`w-3 h-3 rounded-[3px] ${c}`} />)}
        Más
      </div>
    </section>
  )
}
