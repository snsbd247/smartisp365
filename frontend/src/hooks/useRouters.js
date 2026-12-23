import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// চালু রাউটারের নাম (কানেকশনের ফর্ম ও ফিল্টারে)
export function useRouters() {
  return useQuery({
    queryKey: ['studio', 'router-options'],
    queryFn: async () => (await api.get('/studio/network/routers/options')).data.data,
    staleTime: 60_000,
  })
}
