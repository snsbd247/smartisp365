import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// ব্রাঞ্চ, জোন, এলাকা, প্যাকেজ ও রিসেলারের ড্রপডাউন
export function useCustomerOptions() {
  return useQuery({
    queryKey: ['studio', 'customer-options'],
    queryFn: async () => (await api.get('/studio/customers/options')).data.data,
    staleTime: 60_000,
  })
}
