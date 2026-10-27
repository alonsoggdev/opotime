import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchExams, createExam, updateExam, deleteExam, reorderExams, updateProcess, startNewProcess } from '../services/exams'
import type { CreateExamPayload, ExamsResponse, UpdateExamPayload, UpdateProcessPayload } from '../services/exams'
import type { Exam, Process } from '../types'

// Proceso activo y sus pruebas (GET /api/exams)
export function useExams() {
  return useQuery<ExamsResponse, Error>({
    queryKey: ['exams'],
    queryFn: fetchExams,
  })
}

export function useCreateExam() {
  const queryClient = useQueryClient()

  return useMutation<{ exam: Exam }, Error, CreateExamPayload>({
    mutationFn: (payload) => createExam(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
      // La primera prueba se queda con los temas sin prueba
      queryClient.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}

export function useUpdateExam() {
  const queryClient = useQueryClient()

  return useMutation<{ exam: Exam }, Error, { id: number; payload: UpdateExamPayload }>({
    mutationFn: ({ id, payload }) => updateExam(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
    },
  })
}

export function useDeleteExam() {
  const queryClient = useQueryClient()

  return useMutation<{ deleted: number; topics_moved_to: number }, Error, { id: number; moveTopicsTo?: number }>({
    mutationFn: ({ id, moveTopicsTo }) => deleteExam(id, moveTopicsTo),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
      queryClient.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}

export function useReorderExams() {
  const queryClient = useQueryClient()

  return useMutation<{ exams: Exam[] }, Error, number[]>({
    mutationFn: (ids) => reorderExams(ids),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
    },
  })
}

export function useStartNewProcess() {
  const queryClient = useQueryClient()

  return useMutation<{ process: Process; exams: Exam[] }, Error, string | undefined>({
    mutationFn: (name) => startNewProcess(name),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
      queryClient.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}

export function useUpdateProcess() {
  const queryClient = useQueryClient()

  return useMutation<{ process: Process }, Error, UpdateProcessPayload>({
    mutationFn: (payload) => updateProcess(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exams'] })
    },
  })
}
