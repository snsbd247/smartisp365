import { useEffect } from 'react'
import { setTitle } from '@/utils/title'

export function usePageTitle(page) {
  useEffect(() => {
    setTitle({ page })
    return () => setTitle({ page: null })
  }, [page])
}
