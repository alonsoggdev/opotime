import { useQuery, useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  fetchQuestions, fetchQuestionsSummary, createQuestion, updateQuestion, deleteQuestion,
  deleteQuestionsBatch, assignQuestions, importQuestions,
} from '../services/questions'
import type { ImportQuestionsPayload, QuestionInput } from '../services/questions'

export const QUESTIONS_KEY = ['questions'] as const

// Todo el banco en versión ligera (para contadores y reparto por tema)
export function useQuestions() {
  return useQuery({
    queryKey: [...QUESTIONS_KEY, 'summary'],
    queryFn: fetchQuestionsSummary,
    select: (data) => data.questions,
  })
}

// Listado completo del banco, paginado y filtrado en el servidor
export function useQuestionsPage(filter: string, search: string) {
  return useInfiniteQuery({
    queryKey: [...QUESTIONS_KEY, 'list', filter, search],
    queryFn: ({ pageParam }) => fetchQuestions({ page: pageParam, filter, search }),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.has_more ? last.page + 1 : undefined),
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
