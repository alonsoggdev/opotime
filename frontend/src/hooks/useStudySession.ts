import { useMutation, useQueryClient } from '@tanstack/react-query'
import { startSession, endSession } from '../services/studySessions'
import { createReview } from '../services/topicReviews'

export function useStartSession() {
  return useMutation({
    mutationFn: startSession,
  })
}

export function useEndSession() {
  return useMutation({
    mutationFn: (sessionId: number) => endSession(sessionId),
  })
}

export function useCreateReview() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: createReview,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['topics'] })
    },
  })
}
