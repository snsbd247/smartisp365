import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// মেনুর ব্যাজ ও ট্যাবের সংখ্যা: আবেদন ও মাঠের কাজ
export function useFieldCounts(enabled = true) {
  return useQuery({
    queryKey: ['studio', 'field-counts'],
    queryFn: async () => (await api.get('/studio/field/counts')).data.data,
    enabled,
    refetchInterval: 120_000,
  })
}

// কাকে কাজ দেওয়া যায় (কার হাতে কয়টা কাজ সহ)
export function useWorkers() {
  return useQuery({ queryKey: ['studio', 'work-options'], queryFn: async () => (await api.get('/studio/work-orders/options')).data.data.assignees, staleTime: 30_000 })
}
