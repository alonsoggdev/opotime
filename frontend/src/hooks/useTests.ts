import { useQuery, useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchTest, fetchTests, fetchAvailableQuestions, createTest, completeTest, deleteTest } from '../services/tests'
import { OPPY_KEY } from './useOppy'
import type { AvailableTestsPayload, CompleteTestPayload, CreateTestPayload } from '../services/tests'
import { QUESTIONS_KEY } from './useQuestions'
import { TOPICS_KEY } from './useTopics'

export const TESTS_KEY = ['tests'] as const

// Historial paginado; las estadísticas llegan con la primera página
export function useTests() {
  return useInfiniteQuery({
    queryKey: [...TESTS_KEY, 'list'],
    queryFn: ({ pageParam }) => fetchTests(pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.has_more ? last.page + 1 : undefined),
  })
}

// Un test concreto (null: ninguno). Se recarga al corregirlo.
export function useTest(id: number | null) {
  return useQuery({
    queryKey: [...TESTS_KEY, 'detail', id],
    queryFn: () => fetchTest(id as number),
    enabled: id !== null,
  })
}

// Preguntas que entran con un filtro, calculadas por el servidor (p. ej. las falladas)
export function useAvailableQuestions(payload: AvailableTestsPayload, enabled: boolean) {
  return useQuery({
    queryKey: [...TESTS_KEY, 'available', payload],
    queryFn: () => fetchAvailableQuestions(payload),
    enabled,
  })
}

export function useCreateTest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreateTestPayload) => createTest(payload),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: TESTS_KEY }) },
  })
}

export function useCompleteTest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: CompleteTestPayload }) => completeTest(id, payload),
    onSuccess: (detail, { id }) => {
      // Quien siga este test (la sesión libre) lo ve corregido al momento, sin esperar a recargarlo
      qc.setQueryData([...TESTS_KEY, 'detail', id], detail)
      // Un test corregido puede completar un día del calendario de estudio
      void qc.invalidateQueries({ queryKey: ['study-plan'] })
      // La corrección cambia el historial, las estadísticas de cada pregunta y el SM-2 de los temas
      void qc.invalidateQueries({ queryKey: TESTS_KEY })
      void qc.invalidateQueries({ queryKey: QUESTIONS_KEY })
      void qc.invalidateQueries({ queryKey: TOPICS_KEY })
      void qc.invalidateQueries({ queryKey: ['review-history'] })
      // Oppy quita el aviso de un test ya hecho y actualiza sus consejos
      void qc.invalidateQueries({ queryKey: OPPY_KEY })
    },
  })
}

export function useDeleteTest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteTest(id),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: OPPY_KEY })
      void qc.invalidateQueries({ queryKey: TESTS_KEY })
      void qc.invalidateQueries({ queryKey: ['study-plan'] })
    },
  })
}
