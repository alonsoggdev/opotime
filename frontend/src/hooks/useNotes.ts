import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { fetchNotesSummary, searchNotes, sendFailuresToNotes } from '../services/notes'
import { TESTS_KEY } from './useTests'

export const NOTES_KEY = ['notes'] as const

// Temas con apuntes (resumen ligero, sin el documento)
export function useNotesSummary() {
  return useQuery({
    queryKey: [...NOTES_KEY, 'summary'],
    queryFn: fetchNotesSummary,
    select: (data) => data.notes,
  })
}

// Búsqueda dentro del texto de los apuntes
export function useNotesSearch(query: string) {
  const term = query.trim()
  return useQuery({
    queryKey: [...NOTES_KEY, 'search', term],
    queryFn: () => searchNotes(term),
    enabled: term.length >= 2,
    select: (data) => data.results,
    staleTime: 15_000,
  })
}

export function useSendFailuresToNotes() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: sendFailuresToNotes,
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: NOTES_KEY })
      void qc.invalidateQueries({ queryKey: TESTS_KEY })
    },
  })
}
