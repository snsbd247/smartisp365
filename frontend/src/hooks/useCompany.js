import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { API_ORIGIN } from '@/config'
import { setTitle } from '@/utils/title'

export const COMPANY_KEY = ['public-company']

export const logoUrl = (version) => (version ? `${API_ORIGIN}/api/v1/public/company/logo?v=${version}` : null)

// কোম্পানির নাম, যোগাযোগ ও লোগো (Studio → সেটিংস → কোম্পানি) — ওয়েবসাইট ও লগিন পেজে।
// নাম সেট না থাকলে অ্যাপের নাম।
export function useCompany() {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: COMPANY_KEY,
    queryFn: async () => (await api.get('/public/company', { skipAuthEvent: true })).data.data,
    staleTime: 5 * 60_000,
  })
  const name = data?.name || t('app.name')

  useEffect(() => {
    setTitle({ company: name })
  }, [name])

  return { ...data, name, logo: logoUrl(data?.logo_version) }
}
