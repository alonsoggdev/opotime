import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { startSession, endSession } from '../services/studySessions'
import { createReview, getTodayReviews } from '../services/topicReviews'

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

export function useTodayReviews() {
  return useQuery({
    queryKey: ['today-reviews'],
    queryFn: getTodayReviews,
  })
}

export function useCreateReview() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: createReview,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['topics'] })
      queryClient.invalidateQueries({ queryKey: ['today-reviews'] })
    },
  })
}
