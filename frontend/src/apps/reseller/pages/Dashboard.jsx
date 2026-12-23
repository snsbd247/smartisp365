import { Link } from 'react-router-dom'
import { Card, Col, Result, Row, Skeleton, Statistic, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import NoticeBoard, { Marquee } from '@/components/NoticeBoard'
import { money } from '@/utils/money'

export default function Dashboard() {
  const { t } = useTranslation()
  const { data, error } = useQuery({ queryKey: ['reseller', 'dashboard'], queryFn: async () => (await api.get('/reseller/dashboard')).data.data, refetchInterval: 60_000 })
  // অফিসের নোটিশ (রিসেলারদের জন্য বা সবার জন্য)
  const { data: notices } = useQuery({ queryKey: ['reseller', 'notices'], queryFn: async () => (await api.get('/reseller/notices')).data.data, refetchInterval: 300_000 })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const total = Object.entries(data.by_status).reduce((sum, [status, n]) => sum + (status === 'left' ? 0 : n), 0)
  const cards = [
    ['reseller.balance', money(data.balance), '/reseller/balance', data.credit_limit > 0 && `${t('reseller.creditLimit')} ${money(data.credit_limit)}`],
    ['reseller.customers', total, '/reseller/customers', t('dashboard.suspended', { n: data.by_status.suspended ?? 0 })],
    ['dashboard.expiringSoon', data.expiring_3_days, '/reseller/recharge'],
    ['dashboard.totalDue', money(data.due), '/reseller/recharge'],
    ['reseller.monthRecharge', money(data.month_recharge), '/reseller/commission'],
    ['reseller.monthCommission', money(data.month_commission), '/reseller/commission'],
  ]
  return (
    <>
      <Marquee items={notices?.marquee} />
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('menu.dashboard')}
      </Typography.Title>
      <Row gutter={[16, 16]}>
        {cards.map(([title, value, to, note]) => (
          <Col key={title} xs={24} sm={12} lg={8}>
            <Link to={to}>
              <Card hoverable>
                <Statistic title={t(title)} value={value} />
                <Typography.Text type="secondary">{note || '\u00a0'}</Typography.Text>
              </Card>
            </Link>
          </Col>
        ))}
      </Row>
      <NoticeBoard notices={notices?.notices} style={{ marginTop: 16 }} />
    </>
  )
}
