import { create } from 'zustand'

export interface ActiveSession {
  sessionId: number
  topicId: number
  topicTitle: string
  topicNumber: number
  startedAt: string
  pomodoroEnabled: boolean
}

interface AppStore {
  activeSession: ActiveSession | null
  setActiveSession: (session: ActiveSession) => void
  clearActiveSession: () => void
}

export const useAppStore = create<AppStore>((set) => ({
  activeSession: null,
  setActiveSession: (session) => set({ activeSession: session }),
  clearActiveSession: () => set({ activeSession: null }),
}))
