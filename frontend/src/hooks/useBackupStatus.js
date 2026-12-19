import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'

export const BACKUPS_KEY = ['studio', 'backups']

// ব্যাকআপ পেজ ও ড্যাশবোর্ড দুই জায়গায় লাগে
export function useBackupStatus(options) {
  return useQuery({
    queryKey: [...BACKUPS_KEY, 'status'],
    queryFn: async () => (await api.get('/studio/backups/status')).data.data,
    refetchInterval: 30000,
    ...options,
  })
}
