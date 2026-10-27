import { TYPE_OPTIONS, PENALTY_OPTIONS, distributionTotal, draftKey, hasTest } from '../utils/examFormat'
import type { BlockGroupDraft, ExamFormatValue } from '../utils/examFormat'

// Tipo de prueba + configuración del ejercicio tipo test.
// Se usa en el onboarding (Dashboard → ExamInfoForm) y en la página Mi proceso.

const OPTIONS_COUNT = ['2', '3', '4', '5']

export interface BlockOption {
  id: number
  name: string
}

// ─── Reparto de preguntas por bloques ─────────────────────────────────────────
// Cada grupo tiene uno o varios bloques y un nº de preguntas. Con varios bloques, las
// preguntas del grupo salen al azar de cualquiera de ellos (sin proporción fija).

function BlockDistribution({
  blocks,
  groups,
  totalHint,
  onChange,
}: {
  blocks: BlockOption[]
  groups: BlockGroupDraft[]
  totalHint: number | null
  onChange: (groups: BlockGroupDraft[]) => void
}) {
  const used = new Map<number, string>()
  groups.forEach((g) => g.category_ids.forEach((id) => used.set(id, g.key)))
  const unassigned = blocks.filter((b) => !used.has(b.id))
  const total = distributionTotal(groups)

  function update(key: string, patch: Partial<BlockGroupDraft>) {
    onChange(groups.map((g) => (g.key === key ? { ...g, ...patch } : g)))
  }

  function toggleBlock(group: BlockGroupDraft, blockId: number) {
    const has = group.category_ids.includes(blockId)
    update(group.key, {
      category_ids: has ? group.category_ids.filter((id) => id !== blockId) : [...group.category_ids, blockId],
    })
  }

  // Un grupo por bloque, repartiendo el total actual a partes iguales
  function onePerBlock() {
    const each = totalHint && blocks.length > 0 ? Math.floor(totalHint / blocks.length) : 0
    onChange(blocks.map((b) => ({ key: draftKey(), category_ids: [b.id], count: each > 0 ? String(each) : '' })))
  }

  return (
    <div className="space-y-3">
      {groups.map((g, i) => (
        <div key={g.key} className="rounded-xl border border-outline-variant/60 bg-surface p-3 space-y-2.5">
          <div className="flex items-center gap-2">
            <span className="text-xs font-bold uppercase tracking-wide text-on-surface-variant flex-1">
              Grupo {i + 1}
              {g.category_ids.length > 1 && <span className="normal-case font-medium tracking-normal"> · al azar entre {g.category_ids.length} bloques</span>}
            </span>
            <input
              type="number"
              min="1"
              value={g.count}
              onChange={(e) => update(g.key, { count: e.target.value })}
              placeholder="Nº"
              className="w-20 bg-surface border border-outline-variant rounded-lg px-2 py-1.5 text-sm text-on-surface text-right focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
            />
            <span className="text-xs text-on-surface-variant">preg.</span>
            <button
              type="button"
              onClick={() => onChange(groups.filter((x) => x.key !== g.key))}
              className="text-outline hover:text-error transition-colors"
              title="Quitar grupo"
            >
              <span className="material-symbols-outlined text-lg">delete</span>
            </button>
          </div>
          <div className="flex flex-wrap gap-1.5">
            {blocks.map((b) => {
              const owner = used.get(b.id)
              const mine = g.category_ids.includes(b.id)
              // Un bloque solo puede estar en un grupo
              if (owner && !mine) return null
              return (
                <button
                  key={b.id}
                  type="button"
                  onClick={() => toggleBlock(g, b.id)}
                  className={`px-2.5 py-1 rounded-lg text-xs font-semibold transition-all active:scale-[0.97] ${
                    mine ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
                  }`}
                >
                  {b.name}
                </button>
              )
            })}
          </div>
          {g.category_ids.length === 0 && <p className="text-xs text-error">Elige al menos un bloque para este grupo.</p>}
        </div>
      ))}

      <div className="flex flex-wrap gap-x-4 gap-y-2">
        {unassigned.length > 0 && (
          <button
            type="button"
            onClick={() => onChange([...groups, { key: draftKey(), category_ids: [], count: '' }])}
            className="flex items-center gap-1 text-sm text-primary font-medium hover:underline underline-offset-4"
          >
            <span className="material-symbols-outlined text-base">add</span>
            Añadir grupo
          </button>
        )}
        <button
          type="button"
          onClick={onePerBlock}
          className="flex items-center gap-1 text-sm text-primary font-medium hover:underline underline-offset-4"
        >
          <span className="material-symbols-outlined text-base">view_agenda</span>
          Un grupo por bloque
        </button>
      </div>

      <div className="text-xs text-on-surface-variant space-y-1">
        <p>
          Total: <strong className="text-on-surface">{total} preguntas</strong>
        </p>
        {unassigned.length > 0 && groups.length > 0 && (
          <p>Sin preguntas en el examen: {unassigned.map((b) => b.name).join(', ')}.</p>
        )}
      </div>
    </div>
  )
}

// ─── Tipo de prueba y configuración del test ──────────────────────────────────

export function ExamFormatFields({
  value,
  onChange,
  variant = 'boxed',
  blocks = [],
  showTypePicker = true,
}: {
  value: ExamFormatValue
  onChange: (value: ExamFormatValue) => void
  variant?: 'boxed' | 'underline'
  // Bloques del temario del usuario, para el reparto de preguntas
  blocks?: BlockOption[]
  // Sin selector, solo se muestra la configuración del test (si el tipo la tiene)
  showTypePicker?: boolean
}) {
  const byBlocks = value.distribution.length > 0
  const total = distributionTotal(value.distribution)

  function setByBlocks(on: boolean) {
    if (!on) {
      // Al quitar el reparto se conserva su total como nº de preguntas
      onChange({ ...value, distribution: [], test_question_count: total > 0 ? String(total) : value.test_question_count })
      return
    }
    const current = parseInt(value.test_question_count, 10) || 0
    const each = current && blocks.length > 0 ? Math.floor(current / blocks.length) : 0
    onChange({
      ...value,
      distribution: blocks.map((b) => ({ key: draftKey(), category_ids: [b.id], count: each > 0 ? String(each) : '' })),
    })
  }

  const set = <K extends keyof ExamFormatValue>(key: K, v: ExamFormatValue[K]) => onChange({ ...value, [key]: v })

  const inputClass = variant === 'underline'
    ? 'w-full bg-transparent border-0 border-b-2 border-surface-container-highest focus:border-primary pb-2 pt-1 transition-all text-on-surface placeholder:text-outline-variant outline-none focus:outline-none focus:ring-0'
    : 'w-full bg-surface border border-outline-variant rounded-xl px-4 py-2.5 text-sm text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary transition-colors'
  const labelClass = variant === 'underline'
    ? 'block text-sm font-semibold text-on-surface'
    : 'block text-xs font-semibold text-on-surface-variant mb-1.5'

  function chip(active: boolean) {
    return `px-3 py-1.5 rounded-lg text-sm font-semibold transition-all active:scale-[0.97] ${
      active
        ? 'bg-primary text-on-primary'
        : 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high'
    }`
  }

  return (
    <div className="space-y-5">
      {showTypePicker && <div className="space-y-2">
        <p className={labelClass}>Tipo de prueba</p>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
          {TYPE_OPTIONS.map((opt) => {
            const active = value.type === opt.value
            return (
              <button
                key={opt.value}
                type="button"
                onClick={() => set('type', opt.value)}
                className={`flex sm:flex-col items-center sm:items-start gap-3 sm:gap-1 text-left rounded-xl border px-3 py-3 transition-all active:scale-[0.98] ${
                  active
                    ? 'border-primary bg-primary/5'
                    : 'border-outline-variant/60 hover:bg-surface-container-low'
                }`}
              >
                <span
                  className={`material-symbols-outlined text-xl ${active ? 'text-primary' : 'text-on-surface-variant'}`}
                  style={active ? { fontVariationSettings: "'FILL' 1" } : {}}
                >
                  {opt.icon}
                </span>
                <span>
                  <span className={`block text-sm font-semibold ${active ? 'text-primary' : 'text-on-surface'}`}>{opt.label}</span>
                  <span className="block text-xs text-on-surface-variant leading-snug">{opt.description}</span>
                </span>
              </button>
            )
          })}
        </div>
      </div>}

      {hasTest(value.type) && (
        <div className="space-y-5 rounded-xl bg-surface-container-low/60 p-4">
          <div className="grid grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <label className={labelClass}>Nº de preguntas</label>
              <input
                type="number"
                min="1"
                value={byBlocks ? String(total) : value.test_question_count}
                readOnly={byBlocks}
                title={byBlocks ? 'Suma del reparto por bloques' : undefined}
                onChange={(e) => set('test_question_count', e.target.value)}
                placeholder="Ej. 100"
                className={`${inputClass} ${byBlocks ? 'opacity-60 cursor-not-allowed' : ''}`}
              />
            </div>
            <div className="space-y-1.5">
              <label className={labelClass}>Duración (min)</label>
              <input
                type="number"
                min="1"
                value={value.test_duration_minutes}
                onChange={(e) => set('test_duration_minutes', e.target.value)}
                placeholder="Ej. 90"
                className={inputClass}
              />
            </div>
          </div>

          <div className="space-y-2">
            <p className={labelClass}>Respuestas por pregunta</p>
            <div className="flex flex-wrap gap-2">
              {OPTIONS_COUNT.map((n) => (
                <button key={n} type="button" onClick={() => set('test_options_count', n)} className={chip(value.test_options_count === n)}>
                  {n}
                </button>
              ))}
            </div>
          </div>

          <div className="space-y-2">
            <p className={labelClass}>¿Cuánto resta cada fallo?</p>
            <div className="flex flex-wrap gap-2">
              {PENALTY_OPTIONS.map((opt) => (
                <button key={opt.value} type="button" onClick={() => set('test_penalty', opt.value)} className={chip(value.test_penalty === opt.value)}>
                  {opt.label}
                </button>
              ))}
            </div>
            <p className="text-xs text-on-surface-variant">
              Lo habitual es que cada fallo reste una fracción de acierto (por ejemplo, 3 fallos anulan 1 acierto con 1/3).
            </p>
          </div>

          <div className="space-y-2">
            <p className={labelClass}>Preguntas por bloque</p>
            {blocks.length === 0 ? (
              <p className="text-xs text-on-surface-variant">
                Cuando tus temas tengan bloques podrás indicar cuántas preguntas salen de cada uno.
              </p>
            ) : (
              <>
                <div className="flex flex-wrap gap-2">
                  <button type="button" onClick={() => setByBlocks(false)} className={chip(!byBlocks)}>
                    De todo el temario
                  </button>
                  <button type="button" onClick={() => setByBlocks(true)} className={chip(byBlocks)}>
                    Repartidas por bloques
                  </button>
                </div>
                {byBlocks && (
                  <BlockDistribution
                    blocks={blocks}
                    groups={value.distribution}
                    totalHint={total || parseInt(value.test_question_count, 10) || null}
                    onChange={(distribution) => onChange({ ...value, distribution })}
                  />
                )}
              </>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
