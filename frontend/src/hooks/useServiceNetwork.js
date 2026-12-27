import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// এক কানেকশনের অনলাইন অবস্থা, সেশন, ৩০ দিনের ব্যবহার ও IP এর ইতিহাস; রাউটার যুক্ত না থাকলে আনে না
export function useServiceNetwork(service) {
  return useQuery({
    queryKey: ['studio', 'service-network', service?.id],
    queryFn: async () => (await api.get(`/studio/services/${service.id}/network`)).data.data,
    enabled: !!service?.router_id,
    refetchInterval: 60_000,
  })
}
