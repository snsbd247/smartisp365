import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

// বিভাগ, পদ, কর্মচারী, লগিন, ছুটির ধরন ও নিয়ম
export function useHrmOptions() {
  return useQuery({ queryKey: ['hrm', 'options'], queryFn: async () => (await api.get('/studio/hrm/options')).data.data, staleTime: 30_000 })
}

export const employeeOptions = (list = [], all = false) => list.filter((e) => all || e.status === 'active').map((e) => ({ value: e.id, label: `${e.name} (${e.code})` }))
