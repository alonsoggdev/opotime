import { useEffect, useState } from 'react'
import changelog from '../data/changelog.json'
import { usePreferences, useUpdatePreference } from '../hooks/usePreferences'

const LATEST = changelog[0]

export function WhatsNewModal() {
  const { data: preferences, isLoading } = usePreferences()
  const { mutate: updatePref } = useUpdatePreference()
  const [open, setOpen] = useState(false)

  useEffect(() => {
    if (isLoading || !preferences) return
    const seen = preferences.last_seen_version
    if (seen !== LATEST.version) {
      setOpen(true)
    }
  }, [isLoading, preferences])

  function dismiss() {
    setOpen(false)
    updatePref({ key: 'last_seen_version', value: LATEST.version })
  }

  if (!open) return null

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
      <div className="bg-surface rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-10 h-10 rounded-full signature-gradient flex items-center justify-center shrink-0">
            <span
              className="material-symbols-outlined text-on-primary text-xl"
              style={{ fontVariationSettings: "'FILL' 1" }}
            >
              auto_awesome
            </span>
          </div>
          <div>
            <p className="text-xs font-semibold text-outline uppercase tracking-wide">
              Versión {LATEST.version} · {LATEST.date}
            </p>
            <h2 className="font-headline font-bold text-lg text-on-surface leading-tight">
              Novedades
            </h2>
          </div>
        </div>

        <p className="text-sm text-on-surface-variant leading-relaxed mb-6">
          {LATEST.description}
        </p>

        <button
          type="button"
          onClick={dismiss}
          className="w-full signature-gradient text-on-primary font-bold text-sm py-3 rounded-xl hover:scale-[1.02] active:scale-[0.98] transition-all"
        >
          Entendido
        </button>
      </div>
    </div>
  )
}
