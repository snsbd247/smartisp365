import { useQuery } from '@tanstack/react-query'
import api from '@/api/client'
import { APP_PATH } from '@/config'

/** ব্রাউজারে অ্যাপের ঠিকানা (যেমন http://103.154.48.25/smartisp) — গেটওয়ে থেকে এখানেই ফেরে */
export const appBase = () => `${window.location.origin}${APP_PATH}`

/** চালু গেটওয়ে ও টাকার সীমা (লগিন ছাড়াই) */
export function usePayOptions() {
  return useQuery({
    queryKey: ['public', 'pay-options'],
    queryFn: async () => (await api.get('/public/pay/options', { skipAuthEvent: true })).data.data,
    staleTime: 60_000,
  })
}
