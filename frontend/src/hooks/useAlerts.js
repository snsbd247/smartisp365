import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { App } from 'antd'
import api, { apiErrorMessage } from '@/api/client'

export const ALERTS_KEY = ['studio', 'alerts']

// এখনো ঠিক হয়নি এমন অ্যালার্ট (হেডারের বেল, ড্যাশবোর্ড)
export function useActiveAlerts(enabled) {
  return useQuery({
    queryKey: [...ALERTS_KEY, 'active'],
    queryFn: async () => (await api.get('/studio/alerts/active')).data.data,
    refetchInterval: 60000,
    enabled,
  })
}

export function useAcknowledge() {
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id) => api.post(`/studio/alerts/${id}/acknowledge`),
    onError: (e) => message.error(apiErrorMessage(e)),
    onSettled: () => queryClient.invalidateQueries({ queryKey: ALERTS_KEY }),
  })
}
