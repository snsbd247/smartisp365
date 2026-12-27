import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// স্ট্যাটাস অনুযায়ী কাস্টমার ও KYC যাচাই বাকি: { by_status: { active: 12, … }, kyc_pending }
export function useCustomerSummary(enabled) {
  return useQuery({
    queryKey: ['studio', 'customers', 'summary'],
    queryFn: async () => (await api.get('/studio/customers/summary')).data.data,
    enabled,
    staleTime: 30_000,
  })
}
