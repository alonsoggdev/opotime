import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createAnnex, deleteAnnex, fetchAnnexes, updateAnnex } from '../services/annexes'
import { NOTES_KEY } from './useNotes'

export const ANNEXES_KEY = ['annexes'] as const

// Anexos del usuario (lista ligera, sin el documento)
export function useAnnexes() {
  return useQuery({
    queryKey: ANNEXES_KEY,
    queryFn: fetchAnnexes,
    select: (data) => data.annexes,
  })
}

export function useCreateAnnex() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: createAnnex,
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ANNEXES_KEY }) },
  })
}

export function useUpdateAnnex() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: { title?: string; topic_id?: number | null } }) => updateAnnex(id, payload),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ANNEXES_KEY }) },
  })
}

export function useDeleteAnnex() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: deleteAnnex,
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ANNEXES_KEY })
      void qc.invalidateQueries({ queryKey: NOTES_KEY })
    },
  })
}
