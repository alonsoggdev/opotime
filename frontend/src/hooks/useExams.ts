import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchExams, createExam } from '../services/exams'
import type { CreateExamPayload, ExamsResponse } from '../services/exams'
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
