import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchPractice, createPractice, deletePractice } from '../services/practice'
import type { CreatePracticePayload } from '../services/practice'

export function usePractice(examId: number | null) {
  return useQuery({
    queryKey: ['practice', examId],
    queryFn: () => fetchPractice(examId as number),
    enabled: examId !== null,
  })
}

export function useCreatePractice() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreatePracticePayload) => createPractice(payload),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['practice'] })
      // Un caso práctico completa su día del calendario
      void queryClient.invalidateQueries({ queryKey: ['study-plan'] })
      // Totales de práctica de la prueba y SM-2 de los temas trabajados
      void queryClient.invalidateQueries({ queryKey: ['exams'] })
      void queryClient.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}

export function useDeletePractice() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deletePractice(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['practice'] })
      // Un caso práctico completa su día del calendario
      void queryClient.invalidateQueries({ queryKey: ['study-plan'] })
      void queryClient.invalidateQueries({ queryKey: ['exams'] })
    },
  })
}
