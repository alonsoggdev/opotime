import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchTopicCategories, createTopicCategory } from '../services/topicCategories'

export const CATEGORIES_KEY = ['topic-categories'] as const

export function useTopicCategories() {
  return useQuery({
    queryKey: CATEGORIES_KEY,
    queryFn: fetchTopicCategories,
    select: (data) => data.categories,
    staleTime: 30_000,
  })
}

export function useCreateTopicCategory() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (name: string) => createTopicCategory(name),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: CATEGORIES_KEY }) },
  })
}
