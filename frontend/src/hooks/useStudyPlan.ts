import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import type { QueryClient } from '@tanstack/react-query'
import {
  addPlanException,
  createDayTest,
  createPlan,
  deletePlan,
  fetchCalendar,
  fetchPlanDay,
  fetchPlanState,
  regeneratePlan,
  removePlanException,
  setBlockPace,
  updatePlanDay,
  updatePlanSettings,
} from '../services/studyPlan'
import type { Comfort, CreatePlanPayload, DayChanges, StudyPlanSettings } from '../services/studyPlan'

// Cualquier cambio puede recolocar el resto del plan: se recargan el estado, los meses y el día de hoy
function invalidatePlan(queryClient: QueryClient) {
  void queryClient.invalidateQueries({ queryKey: ['study-plan'] })
}

export function usePlanState() {
  return useQuery({ queryKey: ['study-plan', 'state'], queryFn: fetchPlanState })
}

export function useCalendar(from: string, to: string, enabled = true) {
  return useQuery({
    queryKey: ['study-plan', 'calendar', from, to],
    queryFn: () => fetchCalendar(from, to),
    enabled,
    placeholderData: (previous) => previous,
  })
}

// Día de hoy del calendario (null si no hay plan o no toca nada)
export function useTodayPlanDay() {
  return useQuery({
    queryKey: ['study-plan', 'day', 'today'],
    queryFn: () => fetchPlanDay('today').catch(() => null),
    staleTime: 60_000,
  })
}

export function useCreatePlan() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreatePlanPayload) => createPlan(payload),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useUpdatePlanSettings() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: { start_date?: string; settings?: Partial<StudyPlanSettings> }) => updatePlanSettings(payload),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useRegeneratePlan() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (reason?: string) => regeneratePlan(reason),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useSetBlockPace() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ blockId, ...payload }: { blockId: number; comfort?: Comfort; topics_per_day?: number | null }) => setBlockPace(blockId, payload),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useAddPlanException() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: addPlanException,
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useRemovePlanException() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (date: string) => removePlanException(date),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useDeletePlan() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: deletePlan,
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useUpdatePlanDay() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ date, changes }: { date: string; changes: DayChanges }) => updatePlanDay(date, changes),
    onSuccess: () => invalidatePlan(queryClient),
  })
}

export function useCreateDayTest() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (date: string) => createDayTest(date),
    onSuccess: () => {
      invalidatePlan(queryClient)
      void queryClient.invalidateQueries({ queryKey: ['tests'] })
    },
  })
}
