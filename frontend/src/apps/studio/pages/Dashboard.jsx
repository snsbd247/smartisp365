import { Link } from 'react-router-dom'
import { Alert, Card, Col, Empty, Progress, Row, Space, Statistic, Table, Tag, Typography, theme } from 'antd'
import {
  ApiOutlined,
  CheckCircleOutlined,
  ClockCircleOutlined,
  CustomerServiceOutlined,
  FileDoneOutlined,
  DollarOutlined,
  RightOutlined,
  RiseOutlined,
  TeamOutlined,
  WarningOutlined,
  WifiOutlined,
} from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { useActiveAlerts } from '@/hooks/useAlerts'
import { useBackupStatus } from '@/hooks/useBackupStatus'
import { colors } from '@/theme'
import { money } from '@/utils/money'
import AlertList from '../components/AlertList'

const CUSTOMER_STATUSES = ['active', 'suspended', 'pending', 'free', 'left']
const INVOICE_STATUSES = ['unpaid', 'partial', 'paid', 'cancelled']

function logStatus(logs, t) {
  if (!logs?.enabled) return { status: logs ? t('btrc.off') : '—' }
  if (!logs.running) return { status: t('btrc.notRunning'), color: 'error' }
  return logs.alerts ? { status: t('btrc.hasAlerts', { count: logs.alerts }), color: 'error' } : { status: t('noc.allOk'), color: 'success' }
}

// কাস্টমার, টাকা, এলাকা, রিসেলার, অ্যালার্ট ও ব্যাকআপের অবস্থা; অনুমতি না থাকলে ওই অংশ দেখায় না।
export default function Dashboard() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { data: stats, error } = useQuery({
    queryKey: ['studio', 'dashboard'],
    queryFn: async () => (await api.get('/studio/dashboard')).data.data,
    refetchInterval: 60_000,
  })
  // মেনুর ব্যাজের সাথে একই query (StudioLayout)
  const { data: approvals } = useQuery({
    queryKey: ['studio', 'approvals-count'],
    queryFn: async () => (await api.get('/studio/approvals/count')).data.data,
    enabled: can('billing.approve'),
    refetchInterval: 120_000,
  })
  const { data: backup } = useBackupStatus({ enabled: can('backup.view') })
  const { data: alerts } = useActiveAlerts(can('health.view'))
  const { data: btrc } = useQuery({
    queryKey: ['studio', 'btrc-sources'],
    queryFn: async () => (await api.get('/studio/btrc/sources')).data.data,
    enabled: can('btrc.view') && !user?.branch_id,
    refetchInterval: 60_000,
    retry: false,
  })

  const { customers, billing, tickets, network, onu } = stats ?? {}
  const byStatus = customers?.by_status ?? {}
  // বন্ধ (left) কাস্টমার মোট সংখ্যায় ধরা হয় না
  const running = Object.entries(byStatus).reduce((sum, [status, n]) => sum + (status === 'left' ? 0 : n), 0)

  const kpis = [
    customers && {
      key: 'totalCustomers',
      icon: <TeamOutlined />,
      value: running,
      to: '/studio/customers',
      note: t('dashboard.newLeft', { n: customers.new_this_month, left: customers.left_this_month }),
    },
    customers && { key: 'activeCustomers', icon: <CheckCircleOutlined />, value: byStatus.active ?? 0, to: '/studio/customers?status=active', note: t('dashboard.suspended', { n: byStatus.suspended ?? 0 }) },
    network && { key: 'onlineNow', icon: <WifiOutlined />, value: network.online, to: '/studio/network/services', note: t('dashboard.offlineN', { n: network.offline }) },
    onu && { key: 'onuOnline', icon: <ApiOutlined />, value: onu.online, to: '/studio/network/olt?tab=onus', note: t('dashboard.onuNote', { n: onu.total, bad: onu.bad }) },
    customers && { key: 'expiringSoon', icon: <ClockCircleOutlined />, value: customers.expiring_3_days, to: '/studio/customers?expiring_days=3' },
    billing && { key: 'todayCollection', icon: <DollarOutlined />, value: money(billing.today), to: '/studio/billing/payments' },
    billing && { key: 'monthCollection', icon: <RiseOutlined />, value: money(billing.month), to: '/studio/billing/payments' },
    billing && { key: 'totalDue', icon: <WarningOutlined />, value: money(billing.due), to: '/studio/billing/dues', note: t('dashboard.dueCustomers', { n: billing.due_customers }) },
    tickets && { key: 'openTickets', icon: <CustomerServiceOutlined />, value: tickets.active, to: '/studio/support/tickets', note: t('dashboard.ticketsOverdue', { n: tickets.overdue }) },
    tickets && { key: 'resolvedToday', icon: <FileDoneOutlined />, value: tickets.resolved_today, to: '/studio/support/tickets?view=all', note: t('dashboard.ticketsUnassigned', { n: tickets.unassigned }) },
  ].filter(Boolean)
  // ৭-৮টি কার্ড হলে এক সারিতে ৪টি, নয়তো ৩টি
  const kpiSpan = kpis.length > 6 && kpis.length !== 9 ? 6 : 8

  const attention = [
    ...(stats?.attention ?? []),
    approvals?.pending > 0 && { key: 'approvals', count: approvals.pending, to: '/studio/billing/approvals' },
  ].filter(Boolean)

  const systemStatus = [
    { key: 'lastBackup', status: <DateText value={backup?.last_success_at} />, color: backup?.last_success_at && (backup.is_stale ? 'error' : 'success') },
    { key: 'logIngestion', ...logStatus(btrc?.status, t) },
  ]

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('menu.dashboard')}
      </Typography.Title>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} style={{ marginBottom: 16 }} />}

      <Row gutter={[16, 16]}>
        {kpis.map((k) => (
          <Col key={k.key} xs={24} sm={12} lg={kpiSpan}>
            <Link to={k.to}>
              <Card hoverable style={{ height: '100%' }}>
                <Statistic title={t(`dashboard.${k.key}`)} value={k.value} prefix={k.icon} />
                <Typography.Text type="secondary">{k.note || '\u00a0'}</Typography.Text>
              </Card>
            </Link>
          </Col>
        ))}
      </Row>

      {customers && (
        <Card size="small" style={{ marginTop: 16 }}>
          <Space wrap size={[8, 8]}>
            <Typography.Text strong style={{ marginRight: 8 }}>
              {t('dashboard.statusTitle')}
            </Typography.Text>
            {CUSTOMER_STATUSES.map((status) => (
              <Link key={status} to={`/studio/customers?status=${status}`}>
                <StatusTag status={status} label={`${t(`status.${status}`)}: ${byStatus[status] ?? 0}`} />
              </Link>
            ))}
          </Space>
        </Card>
      )}

      {(customers || billing) && (
        <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
          {billing && (
            <Col xs={24} lg={12}>
              <BillingProgress billing={billing} />
            </Col>
          )}
          {customers && (
            <Col xs={24} lg={billing ? 12 : 24}>
              <AttentionCard items={attention} />
            </Col>
          )}
        </Row>
      )}

      {billing && (
        <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
          <Col xs={24} lg={16}>
            <Card title={t('dashboard.collectionHistory')} style={{ height: '100%' }}>
              <MonthBars months={billing.months} />
            </Card>
          </Col>
          <Col xs={24} lg={8}>
            <FinanceCard billing={billing} />
          </Col>
        </Row>
      )}

      {(stats?.expiring || stats?.recent_payments) && (
        <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
          {stats.expiring && (
            <Col xs={24} lg={stats.recent_payments ? 12 : 24}>
              <ExpiringCard items={stats.expiring} />
            </Col>
          )}
          {stats.recent_payments && (
            <Col xs={24} lg={stats.expiring ? 12 : 24}>
              <RecentPayments items={stats.recent_payments} />
            </Col>
          )}
        </Row>
      )}

      {(stats?.areas || stats?.resellers) && (
        <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
          {stats.areas && (
            <Col xs={24} lg={stats.resellers ? 14 : 24}>
              <AreaHealth areas={stats.areas} />
            </Col>
          )}
          {stats.resellers && (
            <Col xs={24} lg={stats.areas ? 10 : 24}>
              <ResellerCard resellers={stats.resellers} />
            </Col>
          )}
        </Row>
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

// এই মাসের বিল বনাম আদায় + বিলের অবস্থা
function BillingProgress({ billing }) {
  const { t } = useTranslation()
  const billed = billing.month_billed
  const paid = billing.month_billed_paid
  const percent = billed > 0 ? Math.round((paid / billed) * 100) : 0

  return (
    <Card title={t('dashboard.billingProgress')} style={{ height: '100%' }} extra={<Link to="/studio/billing/invoices">{t('menu.invoices')}</Link>}>
      {billed > 0 ? (
        <>
          <Progress percent={percent} strokeColor={colors.success} />
          <Row gutter={8} style={{ marginTop: 8 }}>
            <Col span={8}>
              <Statistic title={t('dashboard.billed')} value={money(billed)} styles={{ content: { fontSize: 18 } }} />
            </Col>
            <Col span={8}>
              <Statistic title={t('dashboard.collected')} value={money(paid)} styles={{ content: { fontSize: 18, color: colors.success } }} />
            </Col>
            <Col span={8}>
              <Statistic title={t('dashboard.remaining')} value={money(Math.max(0, billed - paid))} styles={{ content: { fontSize: 18, color: colors.danger } }} />
            </Col>
          </Row>
        </>
      ) : (
        <Typography.Paragraph type="secondary">{t('dashboard.noBills')}</Typography.Paragraph>
      )}
      <Space wrap size={[8, 8]} style={{ marginTop: 12 }}>
        {INVOICE_STATUSES.map((status) => {
          const row = billing.invoice_status?.[status]
          return (
            <StatusTag
              key={status}
              status={status}
              label={`${t(`status.${status}`)}: ${row?.count ?? 0}${row?.total ? ` · ${money(row.total)}` : ''}`}
            />
          )
        })}
      </Space>
    </Card>
  )
}

function FinanceCard({ billing }) {
  const { t } = useTranslation()
  const rows = [
    { key: 'todayCollection', value: billing.today },
    { key: 'monthCollection', value: billing.month },
    { key: 'totalDue', value: billing.due, color: colors.danger },
    { key: 'advance', value: billing.advance, color: colors.success },
  ]
  return (
    <Card title={t('dashboard.finance')} style={{ height: '100%' }}>
      {rows.map((r) => (
        <div key={r.key} style={{ display: 'flex', justifyContent: 'space-between', padding: '6px 0' }}>
          <span>{t(`dashboard.${r.key}`)}</span>
          <strong style={{ color: r.color }}>{money(r.value)}</strong>
        </div>
      ))}
      <Typography.Text type="secondary" style={{ display: 'block', margin: '12px 0 4px' }}>
        {t('dashboard.byMethod')}
      </Typography.Text>
      {billing.by_method.length === 0 && <Typography.Text type="secondary">—</Typography.Text>}
      {billing.by_method.map((m) => (
        <div key={m.method} style={{ display: 'flex', justifyContent: 'space-between', padding: '4px 0' }}>
          <span>
            {t(`bill.methods.${m.method}`, m.method)} <Typography.Text type="secondary">({m.count})</Typography.Text>
          </span>
          <span>{money(m.amount)}</span>
        </div>
      ))}
    </Card>
  )
}

function AttentionCard({ items }) {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  return (
    <Card title={t('dashboard.attention')} style={{ height: '100%' }}>
      {items.length === 0 ? (
        <Space>
          <CheckCircleOutlined style={{ color: colors.success }} />
          <Typography.Text type="secondary">{t('dashboard.allClear')}</Typography.Text>
        </Space>
      ) : (
        items.map((item) => (
          <Link
            key={item.key}
            to={item.to}
            style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '10px 0', borderBottom: `1px solid ${token.colorSplit}`, color: token.colorText }}
          >
            <Space>
              <WarningOutlined style={{ color: colors.warning }} />
              {t(`dashboard.att.${item.key}`, { days: item.days })}
            </Space>
            <Space>
              <Tag color="warning" style={{ marginInlineEnd: 0 }}>
                {item.count}
              </Tag>
              <RightOutlined style={{ fontSize: 11, color: token.colorTextTertiary }} />
            </Space>
          </Link>
        ))
      )}
    </Card>
  )
}

function ExpiringCard({ items }) {
  const { t } = useTranslation()
  return (
    <Card
      title={t('dashboard.expiring')}
      style={{ height: '100%' }}
      styles={{ body: { padding: 0 } }}
      extra={<Link to="/studio/customers?expiring_days=7">{t('dashboard.seeAll')}</Link>}
    >
      <Table
        rowKey="id"
        size="small"
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={items}
        locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('dashboard.noExpiring')} /> }}
        columns={[
          {
            title: t('dashboard.customer'),
            key: 'customer',
            render: (_, s) => (
              <Link to={`/studio/customers/${s.customer?.id}`}>
                {s.customer?.name} <Typography.Text type="secondary">{s.customer?.code}</Typography.Text>
              </Link>
            ),
          },
          { title: t('cust.package'), key: 'package', render: (_, s) => s.package || '—' },
          { title: t('cust.expiry'), key: 'expiry', render: (_, s) => <ExpiryText value={s.expiry_at} /> },
        ]}
      />
    </Card>
  )
}

function ExpiryText({ value }) {
  const { t } = useTranslation()
  const days = dayjs(value).startOf('day').diff(dayjs().startOf('day'), 'day')
  return (
    <span style={{ whiteSpace: 'nowrap' }}>
      {dayjs(value).format('DD-MM-YYYY')}{' '}
      <Tag color={days <= 1 ? 'error' : days <= 3 ? 'warning' : 'default'}>{days <= 0 ? t('cust.today') : t('dashboard.inDays', { n: days })}</Tag>
    </span>
  )
}

function RecentPayments({ items }) {
  const { t } = useTranslation()
  return (
    <Card
      title={t('dashboard.recentPayments')}
      style={{ height: '100%' }}
      styles={{ body: { padding: 0 } }}
      extra={<Link to="/studio/billing/payments">{t('dashboard.seeAll')}</Link>}
    >
      <Table
        rowKey="id"
        size="small"
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={items}
        locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('dashboard.noPayments')} /> }}
        columns={[
          {
            title: t('dashboard.customer'),
            key: 'customer',
            render: (_, p) => (
              <Link to={`/studio/customers/${p.customer?.id}`}>
                {p.customer?.name} <Typography.Text type="secondary">{p.customer?.code}</Typography.Text>
              </Link>
            ),
          },
          { title: t('bill.amount'), key: 'amount', align: 'right', render: (_, p) => <strong>{money(p.amount)}</strong> },
          {
            title: t('bill.method'),
            key: 'method',
            render: (_, p) => (
              <>
                {t(`bill.methods.${p.method}`, p.method)}
                {p.collector && <Typography.Text type="secondary"> · {p.collector}</Typography.Text>}
              </>
            ),
          },
          { title: t('audit.time'), key: 'time', render: (_, p) => <DateText value={p.paid_at} /> },
        ]}
      />
    </Card>
  )
}

function AreaHealth({ areas }) {
  const { t } = useTranslation()
  const withDue = areas.items.some((a) => a.due !== null)
  return (
    <Card title={t('dashboard.areaHealth')} style={{ height: '100%' }} styles={{ body: { padding: 0 } }} extra={<Typography.Text type="secondary">{t('dashboard.areaCount', { n: areas.count })}</Typography.Text>}>
      <Table
        rowKey={(a) => a.area_id ?? 'none'}
        size="small"
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={areas.items}
        columns={[
          { title: t('cust.area'), key: 'name', render: (_, a) => a.name ?? <Typography.Text type="secondary">{t('dashboard.noArea')}</Typography.Text> },
          { title: t('dashboard.customer'), key: 'total', align: 'right', render: (_, a) => a.total },
          { title: t('status.active'), key: 'active', align: 'right', render: (_, a) => a.active },
          {
            title: t('status.suspended'),
            key: 'suspended',
            align: 'right',
            render: (_, a) => (a.suspended ? <Typography.Text type="danger">{a.suspended}</Typography.Text> : 0),
          },
          withDue && { title: t('bill.due'), key: 'due', align: 'right', render: (_, a) => money(a.due) },
        ].filter(Boolean)}
      />
    </Card>
  )
}

function ResellerCard({ resellers }) {
  const { t } = useTranslation()
  return (
    <Card
      title={t('dashboard.resellerSummary')}
      style={{ height: '100%' }}
      styles={{ body: { padding: 0 } }}
      extra={<Link to="/studio/resellers">{t('dashboard.seeAll')}</Link>}
    >
      <div style={{ padding: '12px 16px' }}>
        <div>{t('dashboard.resellerStats', { count: resellers.count, active: resellers.active, customers: resellers.customers })}</div>
        {resellers.balance !== null && (
          <Typography.Text type="secondary">
            {t('dashboard.resellerBalance')}: <strong>{money(resellers.balance)}</strong>
            {resellers.low_balance > 0 && (
              <Tag color="warning" style={{ marginInlineStart: 8 }}>
                {t('dashboard.lowBalance', { n: resellers.low_balance })}
              </Tag>
            )}
          </Typography.Text>
        )}
      </div>
      <Table
        rowKey="id"
        size="small"
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={resellers.top}
        columns={[
          { title: t('common.name'), key: 'name', render: (_, r) => (r.status === 'active' ? r.name : <Typography.Text type="secondary">{r.name}</Typography.Text>) },
          { title: t('dashboard.customer'), key: 'customers', align: 'right', render: (_, r) => `${r.active} / ${r.customers}` },
          resellers.balance !== null && {
            title: t('dashboard.balance'),
            key: 'balance',
            align: 'right',
            render: (_, r) => <Typography.Text type={r.balance <= 0 ? 'danger' : undefined}>{money(r.balance)}</Typography.Text>,
          },
        ].filter(Boolean)}
      />
    </Card>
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
