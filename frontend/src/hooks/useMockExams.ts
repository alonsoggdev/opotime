import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchMockExams, createMockExam, completeMockExam } from '../services/mockExams'
import type { CreateMockExamPayload, CompleteMockExamPayload } from '../services/mockExams'

export function useMockExams() {
  return useQuery({
    queryKey: ['mock-exams'],
    queryFn: fetchMockExams,
    select: (data) => data.mock_exams,
  })
}

export function useCreateMockExam() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreateMockExamPayload) => createMockExam(payload),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['mock-exams'] }),
  })
}

export function useCompleteMockExam() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: CompleteMockExamPayload }) =>
      completeMockExam(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['mock-exams'] })
      qc.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}
