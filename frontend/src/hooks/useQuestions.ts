import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  fetchQuestions, createQuestion, updateQuestion, deleteQuestion,
  deleteQuestionsBatch, assignQuestions, importQuestions,
} from '../services/questions'
import type { ImportQuestionsPayload, QuestionInput } from '../services/questions'

export const QUESTIONS_KEY = ['questions'] as const

export function useQuestions() {
  return useQuery({
    queryKey: QUESTIONS_KEY,
    queryFn: fetchQuestions,
    select: (data) => data.questions,
  })
}

function useInvalidatingMutation<TVars, TResult>(mutationFn: (vars: TVars) => Promise<TResult>) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: () => { void qc.invalidateQueries({ queryKey: QUESTIONS_KEY }) },
  })
}

export function useCreateQuestion() {
  return useInvalidatingMutation((payload: QuestionInput) => createQuestion(payload))
}

export function useUpdateQuestion() {
  return useInvalidatingMutation(({ id, payload }: { id: number; payload: Partial<QuestionInput> }) =>
    updateQuestion(id, payload),
  )
}

export function useDeleteQuestion() {
  return useInvalidatingMutation((id: number) => deleteQuestion(id))
}

export function useDeleteQuestionsBatch() {
  return useInvalidatingMutation((ids: number[]) => deleteQuestionsBatch(ids))
}

export function useAssignQuestions() {
  return useInvalidatingMutation(
    ({ ids, topicId, categoryId }: { ids: number[]; topicId: number | null; categoryId: number | null }) =>
      assignQuestions(ids, topicId, categoryId),
  )
}

export function useImportQuestions() {
  return useInvalidatingMutation((payload: ImportQuestionsPayload) => importQuestions(payload))
}
