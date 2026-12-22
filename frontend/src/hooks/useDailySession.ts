import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createSessionTest, fetchDailySession } from '../services/dailySession'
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
