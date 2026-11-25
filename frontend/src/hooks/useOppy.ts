import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createMcpToken, deleteAiSettings, deleteOppyNote, fetchMcpConnections, fetchOppy, fetchTestInsights,
  markOppyNotesRead, revokeMcpConnection, saveAiSettings,
} from '../services/oppy'

export const OPPY_KEY = ['oppy'] as const
export const MCP_CONNECTIONS_KEY = ['mcp-connections'] as const

export function useOppy() {
  return useQuery({ queryKey: OPPY_KEY, queryFn: fetchOppy })
}

export function useTestInsights(testId: number | null) {
  return useQuery({
    queryKey: ['test-insights', testId],
    queryFn: () => fetchTestInsights(testId as number),
    enabled: testId !== null,
  })
}

export function useMarkOppyNotesRead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (ids?: number[]) => markOppyNotesRead(ids),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: OPPY_KEY }) },
  })
}

export function useDeleteOppyNote() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteOppyNote(id),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: OPPY_KEY }) },
  })
}

export function useSaveAiSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: saveAiSettings,
    onSuccess: () => { void qc.invalidateQueries({ queryKey: OPPY_KEY }) },
  })
}

export function useDeleteAiSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: deleteAiSettings,
    onSuccess: () => { void qc.invalidateQueries({ queryKey: OPPY_KEY }) },
  })
}

export function useMcpConnections() {
  return useQuery({ queryKey: MCP_CONNECTIONS_KEY, queryFn: fetchMcpConnections })
}

export function useCreateMcpToken() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (name: string) => createMcpToken(name),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: MCP_CONNECTIONS_KEY }) },
  })
}

export function useRevokeMcpConnection() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => revokeMcpConnection(id),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: MCP_CONNECTIONS_KEY })
      void qc.invalidateQueries({ queryKey: OPPY_KEY })
    },
  })
}
