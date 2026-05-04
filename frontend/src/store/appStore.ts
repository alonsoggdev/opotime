import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export interface ActiveSession {
  sessionId: number
  topicId: number
  topicTitle: string
  topicNumber: number
  startedAt: string
  pomodoroEnabled: boolean
  pomodoroOffset: number
}

interface AppStore {
  activeSession: ActiveSession | null
  setActiveSession: (session: ActiveSession) => void
  clearActiveSession: () => void
  advancePomodoroOffset: (seconds: number) => void
}

export const useAppStore = create<AppStore>()(
  persist(
    (set) => ({
      activeSession: null,
      setActiveSession: (session) => set({ activeSession: session }),
      clearActiveSession: () => set({ activeSession: null }),
      advancePomodoroOffset: (seconds) =>
        set((state) => ({
          activeSession: state.activeSession
            ? { ...state.activeSession, pomodoroOffset: (state.activeSession.pomodoroOffset ?? 0) + seconds }
            : null,
        })),
    }),
    { name: 'opoTime-session' },
  ),
)
