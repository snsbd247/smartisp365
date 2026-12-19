import { Link } from 'react-router-dom'
import { Alert, Card, Col, Row, Statistic, Tag, Typography } from 'antd'
import { CheckCircleOutlined, ClockCircleOutlined, DollarOutlined, RiseOutlined, TeamOutlined, WarningOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import { useActiveAlerts } from '@/hooks/useAlerts'
import { useBackupStatus } from '@/hooks/useBackupStatus'
import { colors } from '@/theme'
import { money } from '@/utils/money'
import AlertList from '../components/AlertList'

// কাস্টমার, টাকা, অ্যালার্ট ও ব্যাকআপের অবস্থা; অনুমতি না থাকলে ওই অংশ দেখায় না। অনলাইন সংখ্যা ফেজ ৩, টিকেট ফেজ ৮।
export default function Dashboard() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: stats, error } = useQuery({
    queryKey: ['studio', 'dashboard'],
    queryFn: async () => (await api.get('/studio/dashboard')).data.data,
    refetchInterval: 60_000,
  })
  const { data: backup } = useBackupStatus({ enabled: can('backup.view') })
  const { data: alerts } = useActiveAlerts(can('health.view'))

  const { customers, billing } = stats ?? {}
  const byStatus = customers?.by_status ?? {}
  // বন্ধ (left) কাস্টমার মোট সংখ্যায় ধরা হয় না
  const running = Object.entries(byStatus).reduce((sum, [status, n]) => sum + (status === 'left' ? 0 : n), 0)

  const kpis = [
    customers && { key: 'totalCustomers', icon: <TeamOutlined />, value: running, to: '/studio/customers', note: t('dashboard.newThisMonth', { n: customers.new_this_month }) },
    customers && { key: 'activeCustomers', icon: <CheckCircleOutlined />, value: byStatus.active ?? 0, to: '/studio/customers?status=active', note: t('dashboard.suspended', { n: byStatus.suspended ?? 0 }) },
    customers && { key: 'expiringSoon', icon: <ClockCircleOutlined />, value: customers.expiring_3_days, to: '/studio/customers?expiring_days=3' },
    billing && { key: 'todayCollection', icon: <DollarOutlined />, value: money(billing.today), to: '/studio/billing/payments' },
    billing && { key: 'monthCollection', icon: <RiseOutlined />, value: money(billing.month), to: '/studio/billing/payments' },
    billing && { key: 'totalDue', icon: <WarningOutlined />, value: money(billing.due), to: '/studio/billing/dues', note: t('dashboard.dueCustomers', { n: billing.due_customers }) },
  ].filter(Boolean)

  const systemStatus = [
    { key: 'lastBackup', status: <DateText value={backup?.last_success_at} />, color: backup?.last_success_at && (backup.is_stale ? 'error' : 'success') },
    { key: 'logIngestion', status: '—' },
  ]

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('menu.dashboard')}
      </Typography.Title>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} style={{ marginBottom: 16 }} />}

      <Row gutter={[16, 16]}>
        {kpis.map((k) => (
          <Col key={k.key} xs={24} sm={12} lg={8}>
            <Link to={k.to}>
              <Card hoverable style={{ height: '100%' }}>
                <Statistic title={t(`dashboard.${k.key}`)} value={k.value} prefix={k.icon} />
                <Typography.Text type="secondary">{k.note || '\u00a0'}</Typography.Text>
              </Card>
            </Link>
          </Col>
        ))}
      </Row>

      {billing && (
        <Card title={t('dashboard.collectionHistory')} style={{ marginTop: 16 }}>
          <MonthBars months={billing.months} />
        </Card>
      )}

      <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
        <Col xs={24} lg={16}>
          <Card title={t('dashboard.alerts')} style={{ minHeight: 240 }}>
            {alerts && <AlertList items={alerts.items} />}
          </Card>
        </Col>
        <Col xs={24} lg={8}>
          <Card title={t('dashboard.systemStatus')} style={{ minHeight: 240 }}>
            {systemStatus.map((item) => (
              <div key={item.key} style={{ display: 'flex', justifyContent: 'space-between', padding: '10px 0' }}>
                {t(`dashboard.${item.key}`)}
                <Tag color={item.color || undefined}>{item.status}</Tag>
              </div>
            ))}
          </Card>
        </Col>
      </Row>
    </>
  )
}

// গত ৬ মাসের কালেকশন
function MonthBars({ months }) {
  const max = Math.max(1, ...months.map((m) => m.amount))
  return (
    <div style={{ display: 'flex', alignItems: 'flex-end', gap: 12, height: 200 }}>
      {months.map((m) => (
        <div key={m.month} style={{ flex: 1, minWidth: 0, textAlign: 'center' }}>
          <div style={{ fontSize: 12 }}>{money(m.amount)}</div>
          <div style={{ height: Math.max(2, (m.amount / max) * 140), background: colors.primary, borderRadius: '4px 4px 0 0', margin: '4px auto', maxWidth: 72 }} />
          <div style={{ fontSize: 12 }}>{dayjs(`${m.month}-01`).format('MM-YYYY')}</div>
        </div>
      ))}
    </div>
  )
}
