import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { fetchPreferences, updatePreference } from '../services/preferences'

export function usePreferences() {
  return useQuery({
    queryKey: ['preferences'],
    queryFn: fetchPreferences,
    select: (data) => data.preferences,
  })
}

export function useUpdatePreference() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ key, value }: { key: string; value: string }) =>
      updatePreference(key, value),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['preferences'] })
    },
  })
}
