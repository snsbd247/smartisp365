import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// প্রকাশ্য প্যাকেজ, জোন/এলাকা ও আবেদন ফর্ম চালু কি না
export function useConnectionOptions() {
  return useQuery({
    queryKey: ['public', 'connection-options'],
    queryFn: async () => (await api.get('/public/connection-options', { skipAuthEvent: true })).data.data,
    staleTime: 300_000,
  })
}
