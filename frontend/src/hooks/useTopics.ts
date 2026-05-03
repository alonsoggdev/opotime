import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  fetchTopics, createTopic, createTopicsBatch,
  updateTopic, deleteTopic, deleteTopicsBatch, deleteAllTopics,
} from '../services/topics'
import type { CreateTopicPayload, CreateTopicsBatchPayload, UpdateTopicPayload } from '../services/topics'

export const TOPICS_KEY = ['topics'] as const

export function useTopics() {
  return useQuery({
    queryKey: TOPICS_KEY,
    queryFn: fetchTopics,
  })
}

export function useCreateTopic() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreateTopicPayload) => createTopic(payload),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}

export function useCreateTopicsBatch() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: CreateTopicsBatchPayload) => createTopicsBatch(payload),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}

export function useUpdateTopic() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: UpdateTopicPayload }) =>
      updateTopic(id, payload),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}

export function useDeleteTopic() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteTopic(id),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}

export function useDeleteTopicsBatch() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (ids: number[]) => deleteTopicsBatch(ids),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}

export function useDeleteAllTopics() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: () => deleteAllTopics(),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: TOPICS_KEY }) },
  })
}
