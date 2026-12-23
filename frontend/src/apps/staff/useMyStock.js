import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// স্টাফ অ্যাপ: নিজের হাতের মাল, সিরিয়াল ও সাম্প্রতিক লেনদেন
export function useMyStock() {
  return useQuery({ queryKey: ['staff', 'inventory'], queryFn: async () => (await api.get('/staff/inventory')).data.data })
}
