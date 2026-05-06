import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchExams, createExam, updateExam } from '../services/exams'
import type { CreateExamPayload, ExamsResponse, UpdateExamPayload } from '../services/exams'
import type { Exam } from '../types'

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
