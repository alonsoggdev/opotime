import { create } from 'zustand'
import { createJSONStorage, persist } from 'zustand/middleware'
import { IS_DEMO } from '../demo/mode'

interface BaseSession {
  sessionId: number
  startedAt: string
  pomodoroEnabled: boolean
  pomodoroOffset: number
}

// Estudio de un tema suelto
export interface TopicStudySession extends BaseSession {
  daily?: undefined
  topicId: number
  topicTitle: string
  topicNumber: number
}

// Sesión de hoy completa en modo concentración: un solo reloj para todos los pasos
export interface DailyStudySession extends BaseSession {
  // done: tareas leídas o saltadas que el servidor no puede saber (ver focusStages)
  daily: { date: string; done: string[] }
}

export type ActiveSession = TopicStudySession | DailyStudySession

interface AppStore {
  activeSession: ActiveSession | null
  setActiveSession: (session: ActiveSession) => void
  clearActiveSession: () => void
  advancePomodoroOffset: (seconds: number) => void
  finishDailyStage: (key: string) => void
  reopenDailyStages: (keys: string[]) => void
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
      finishDailyStage: (key) =>
        set(({ activeSession }) => ({
          activeSession: activeSession?.daily
            ? { ...activeSession, daily: { ...activeSession.daily, done: [...activeSession.daily.done, key] } }
            : activeSession,
        })),
      reopenDailyStages: (keys) =>
        set(({ activeSession }) => ({
          activeSession: activeSession?.daily
            ? { ...activeSession, daily: { ...activeSession.daily, done: activeSession.daily.done.filter((k) => !keys.includes(k)) } }
            : activeSession,
        })),
    }),
    // La demo no debe pisar la sesión de estudio de quien ya tiene cuenta
    { name: 'opoTime-session', storage: createJSONStorage(() => (IS_DEMO ? sessionStorage : localStorage)) },
  ),
)
