import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

export function useOptions() {
  return useQuery({ queryKey: ['reseller', 'options'], queryFn: async () => (await api.get('/reseller/customers/options')).data.data, staleTime: 60_000 })
}
