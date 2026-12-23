import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// kind = olt / switch
export function useDevices(kind) {
  return useQuery({
    queryKey: ['studio', 'devices', kind],
    queryFn: async () => (await api.get('/studio/network/devices', { params: { kind } })).data.data,
    refetchInterval: 30_000,
  })
}
