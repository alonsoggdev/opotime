import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { startSession, endSession, getStudyActivity } from '../services/studySessions'
import { createReview, getReviewHistory, getTodayReviews } from '../services/topicReviews'

export function useStartSession() {
  return useMutation({
    mutationFn: startSession,
  })
}

export function useEndSession() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (sessionId: number) => endSession(sessionId),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: ['study-activity'] }) },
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
      queryClient.invalidateQueries({ queryKey: ['review-history'] })
      queryClient.invalidateQueries({ queryKey: ['study-activity'] })
      // Estudiar un tema cuenta como hecho en el calendario de estudio
      queryClient.invalidateQueries({ queryKey: ['study-plan'] })
    },
  })
}

export function useReviewHistory() {
  return useQuery({
    queryKey: ['review-history'],
    queryFn: getReviewHistory,
  })
}

export function useStudyActivity() {
  return useQuery({
    queryKey: ['study-activity'],
    queryFn: getStudyActivity,
  })
}
