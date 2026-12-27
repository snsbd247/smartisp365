import { Result, Skeleton } from 'antd'
import { BarChartOutlined, CalendarOutlined, DollarOutlined, ExclamationCircleOutlined, TeamOutlined, WalletOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import NoticeBoard, { Marquee } from '@/components/NoticeBoard'
import PageHeader from '@/components/PageHeader'
import Tiles from '@/components/Tiles'
import { money } from '@/utils/money'

export default function Dashboard() {
  const { t } = useTranslation()
  const { data, error } = useQuery({ queryKey: ['reseller', 'dashboard'], queryFn: async () => (await api.get('/reseller/dashboard')).data.data, refetchInterval: 60_000 })
  // অফিসের নোটিশ (রিসেলারদের জন্য বা সবার জন্য)
  const { data: notices } = useQuery({ queryKey: ['reseller', 'notices'], queryFn: async () => (await api.get('/reseller/notices')).data.data, refetchInterval: 300_000 })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const total = Object.entries(data.by_status).reduce((sum, [status, n]) => sum + (status === 'left' ? 0 : n), 0)
  return (
    <>
      <Marquee items={notices?.marquee} />
      <PageHeader title={t('menu.dashboard')} />
      <Tiles
        min={240}
        items={[
          { label: t('reseller.balance'), value: money(data.balance), tone: data.balance <= 0 ? 'bad' : 'good', to: '/reseller/balance', hint: data.credit_limit > 0 && `${t('reseller.creditLimit')} ${money(data.credit_limit)}`, icon: WalletOutlined, color: 'green' },
          { label: t('reseller.customers'), value: total, to: '/reseller/customers', hint: t('dashboard.suspended', { n: data.by_status.suspended ?? 0 }), icon: TeamOutlined, color: 'blue' },
          { label: t('dashboard.expiringSoon'), value: data.expiring_3_days, to: '/reseller/recharge', icon: CalendarOutlined, color: 'orange' },
          { label: t('dashboard.totalDue'), value: money(data.due), tone: data.due > 0 ? 'bad' : '', to: '/reseller/recharge', icon: ExclamationCircleOutlined, color: 'red' },
          { label: t('reseller.monthRecharge'), value: money(data.month_recharge), to: '/reseller/commission', icon: DollarOutlined, color: 'purple' },
          { label: t('reseller.monthCommission'), value: money(data.month_commission), to: '/reseller/commission', icon: BarChartOutlined, color: 'pink' },
        ]}
      />
      <NoticeBoard notices={notices?.notices} style={{ marginTop: 16 }} />
    </>
  )
}
