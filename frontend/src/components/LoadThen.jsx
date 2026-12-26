import { useEffect } from 'react'
import { App } from 'antd'
import { useQuery } from '@tanstack/react-query'
import api, { apiErrorMessage } from '@/api/client'

// তালিকার সারিতে সব তথ্য থাকে না: এডিট ইত্যাদির আগে পুরো তথ্য এনে children(data) দেখায়; না পেলে বার্তা দিয়ে বন্ধ
export default function LoadThen({ url, onClose, children }) {
  const { message } = App.useApp()
  const { data, error } = useQuery({ queryKey: ['load', url], queryFn: async () => (await api.get(url)).data.data, staleTime: 0, gcTime: 0 })
  useEffect(() => {
    if (!error) return
    message.error(apiErrorMessage(error))
    onClose()
  }, [error]) // eslint-disable-line react-hooks/exhaustive-deps
  return data ? children(data) : null
}
