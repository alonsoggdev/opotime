import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createFreeTest, createSessionTest, fetchDailySession, setSessionTopics } from '../services/dailySession'
import type { DailySession } from '../services/dailySession'
import { useAppStore } from '../store/appStore'
import { sessionTopicIds } from '../utils/sessionTopics'
import { updatePreference } from '../services/preferences'

// Cuelga de 'study-plan' para recargarse con todo lo que cambia el calendario: tests corregidos, temas
// estudiados y cambios del plan
const DAILY_SESSION_KEY = ['study-plan', 'daily-session'] as const

export function useDailySession(enabled = true) {
  return useQuery({ queryKey: DAILY_SESSION_KEY, queryFn: fetchDailySession, enabled })
}

export function useCreateSessionTest() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: createSessionTest,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['study-plan'] })
      void queryClient.invalidateQueries({ queryKey: ['tests'] })
    },
  })
}

export function useCreateFreeTest() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: createFreeTest,
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: ['tests'] }) },
  })
}

// Cambia los temas de hoy. La sesión en concentración, si la hay, sigue en marcha con la lista nueva.
export function useSetSessionTopics() {
  const queryClient = useQueryClient()
  const reopenDailyStages = useAppStore((s) => s.reopenDailyStages)
  return useMutation({
    mutationFn: setSessionTopics,
    onSuccess: (session, ids) => {
      const before = queryClient.getQueryData<DailySession>(DAILY_SESSION_KEY)
      const known = before ? sessionTopicIds(before) : []
      const added = ids.filter((id) => !known.includes(id))
      // Un tema que vuelve a la lista no cuenta como leído, y el cierre vuelve a tener sentido aunque se saltara
      if (added.length > 0) reopenDailyStages([...added.flatMap((id) => [`topic-${id}`, `test-${id}`]), 'closing'])
      queryClient.setQueryData(DAILY_SESSION_KEY, session)
      void queryClient.invalidateQueries({ queryKey: ['study-plan'] })
    },
  })
}

// Preferencia que cambia la sesión de hoy (minutos, temas añadidos…)
export function useUpdateSessionPreference() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ key, value }: { key: string; value: string }) => updatePreference(key, value),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['preferences'] })
      return queryClient.invalidateQueries({ queryKey: DAILY_SESSION_KEY })
    },
  })
}
