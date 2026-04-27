import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchTopics, createTopic, createTopicsBatch } from '../services/topics'
import type { CreateTopicPayload, CreateTopicsBatchPayload } from '../services/topics'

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
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: TOPICS_KEY })
    },
  })
}

export function useCreateTopicsBatch() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (payload: CreateTopicsBatchPayload) => createTopicsBatch(payload),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: TOPICS_KEY })
    },
  })
}
