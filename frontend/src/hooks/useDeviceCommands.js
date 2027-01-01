import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// ONU কমান্ডে কোন ঘর লাগে (needs) আর ব্র্যান্ডভেদে নমুনা কমান্ড (templates)
export function useDeviceCommands() {
  return useQuery({
    queryKey: ['studio', 'device-commands'],
    queryFn: async () => (await api.get('/studio/network/device-commands')).data.data,
    staleTime: Infinity,
  })
}
