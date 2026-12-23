import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// টাকার হিসাব (অফিস ক্যাশ, ব্যাংক, bKash…): টাকা নেওয়া-দেওয়ার ফর্মে "কোন হিসাবে" বাছার তালিকা, ব্যালেন্স ছাড়া
export function useMoneyAccounts() {
  return useQuery({
    queryKey: ['studio', 'money-accounts'],
    queryFn: async () => (await api.get('/studio/money-accounts')).data.data,
    staleTime: 60_000,
  })
}
