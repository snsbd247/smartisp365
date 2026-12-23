import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// মেনুর ব্যাজ ও টিকেট পেজের ট্যাবের সংখ্যা (একই query)
export function useTicketCounts(enabled = true) {
  return useQuery({
    queryKey: ['studio', 'ticket-counts'],
    queryFn: async () => (await api.get('/studio/tickets/counts')).data.data,
    enabled,
    refetchInterval: 120_000,
  })
}

// ধরন, কাকে দেওয়া যায়, কোন অবস্থা থেকে কোথায় যাওয়া যায়, SLA
export function useTicketOptions() {
  return useQuery({
    queryKey: ['studio', 'ticket-options'],
    queryFn: async () => (await api.get('/studio/tickets/options')).data.data,
    staleTime: 60_000,
  })
}
