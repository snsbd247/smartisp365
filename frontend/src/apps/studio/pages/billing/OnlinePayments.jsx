import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, Button, Card, Col, DatePicker, Input, Row, Select, Space, Statistic, Tag, Typography } from 'antd'
import { InboxOutlined, SettingOutlined, SyncOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { GatewayName } from '@/components/payment/PayForm'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import CustomerCell from './CustomerCell'

const STATUS_COLORS = { initiated: 'processing', success: 'success', failed: 'error', cancelled: 'default', expired: 'warning' }
const GATEWAYS = ['bkash', 'nagad', 'sslcommerz']

function Summary() {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: ['studio', 'online-summary'],
    queryFn: async () => (await api.get('/studio/online-payments/summary')).data.data,
    refetchInterval: 60_000,
  })
  const cards = [
    ['online.today', data && money(data.today.amount), data && t('online.countN', { n: data.today.count })],
    ['online.month', data && money(data.month.amount), data && t('online.countN', { n: data.month.count })],
    ['online.pending', data?.pending, t('online.pendingHelp')],
    ['online.failedToday', data?.failed_today],
  ]
  return (
    <>
      {data && !data.gateways.length && <Alert type="info" showIcon title={t('online.noGateway')} style={{ marginBottom: 16 }} />}
      {data?.gateways.some((g) => g.sandbox) && <Alert type="warning" showIcon title={t('online.sandboxOn')} style={{ marginBottom: 16 }} />}
      <Row gutter={[16, 16]} style={{ marginBottom: 16 }}>
        {cards.map(([label, value, sub]) => (
          <Col key={label} xs={12} md={6}>
            <Card size="small" style={{ height: '100%' }}>
              <Statistic title={t(label)} value={value ?? 0} loading={!data} />
              {sub && (
                <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                  {sub}
                </Typography.Text>
              )}
            </Card>
          </Col>
        ))}
      </Row>
    </>
  )
}

// Studio → বিলিং → অনলাইন ট্রানজেকশন: পোর্টাল ও Quick Pay এর প্রতিটা চেষ্টা, ফল, "এখনই যাচাই"
export default function OnlinePayments() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const { run } = useAction()
  const [filters, setFilters, view] = useFilters('online-payments')
  const [checking, setChecking] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  async function verify(row) {
    setChecking(row.id)
    await run(() => api.post(`/studio/online-payments/${row.id}/verify`))
    setChecking(null)
  }

  const columns = [
    {
      title: t('online.started'),
      dataIndex: 'created_at',
      render: (v, r) => (
        <>
          <DateText value={v} />
          <div style={{ fontSize: 12, color: '#607D8B' }}>
            {r.ref} · {t(`online.sources.${r.source}`, r.source)}
          </div>
        </>
      ),
    },
    { title: t('menu.customers'), dataIndex: 'customer', render: (c, r) => (c ? <CustomerCell customer={c} /> : r.buyer_mobile || '—') },
    { title: t('pay.method'), dataIndex: 'gateway', render: (g, r) => <GatewayName gateway={g} label={r.gateway_label} sandbox={r.sandbox} /> },
    { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => money(v) },
    {
      title: t('common.status'),
      dataIndex: 'status',
      render: (s, r) => (
        <>
          <Tag color={STATUS_COLORS[s]}>{t(`pay.status.${s}`, s)}</Tag>
          {r.error && (
            <Typography.Paragraph
              type={s === 'initiated' ? 'secondary' : 'danger'}
              ellipsis={{ rows: 2, tooltip: r.error }}
              style={{ margin: '4px 0 0', fontSize: 12, maxWidth: 240 }}
            >
              {r.error}
            </Typography.Paragraph>
          )}
        </>
      ),
    },
    {
      title: 'TrxID',
      dataIndex: 'trx_id',
      render: (v, r) => (
        <>
          {v ? <Typography.Text copyable>{v}</Typography.Text> : '—'}
          {r.payer && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.payer}</div>}
        </>
      ),
    },
    { title: t('bill.receiptNo'), dataIndex: 'payment', render: (p, r) => p?.receipt_no || (r.completed_at ? '—' : '') },
    can('billing.collect') && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, r) =>
        r.status === 'initiated' && (
          <Button size="small" icon={<SyncOutlined />} loading={checking === r.id} onClick={() => verify(r)}>
            {t('online.verify')}
          </Button>
        ),
    },
  ].filter(Boolean)

  return (
    <>
      <PageHeader
        title={t('menu.onlineTransactions')}
        extra={
          <Space wrap>
            <Button icon={<InboxOutlined />} onClick={() => navigate('/studio/billing/mfs-inbox')}>
              {t('menu.mfsInbox')}
            </Button>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => navigate('/studio/settings/gateways')}>
                {t('menu.gateways')}
              </Button>
            )}
          </Space>
        }
      />
      <Summary />
      <DataTable
        url="/studio/online-payments"
        queryKey={['studio', 'online-payments']}
        filters={filters}
        view={view}
        columns={columns}
        refetchInterval={30_000}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('online.searchHint')} style={{ width: 260 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={Object.keys(STATUS_COLORS).map((value) => ({ value, label: t(`pay.status.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('pay.method')}
              style={{ width: 190 }}
              value={filters.gateway}
              onChange={(gateway) => set({ gateway })}
              options={GATEWAYS.map((value) => ({ value, label: t(`pay.gateways.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('online.source')}
              style={{ width: 150 }}
              value={filters.source}
              onChange={(source) => set({ source })}
              options={['portal', 'quick_pay', 'hotspot'].map((value) => ({ value, label: t(`online.sources.${value}`) }))}
            />
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              value={rangeOf(filters)}
              onChange={(range) => set({ from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') })}
            />
          </>
        }
      />
    </>
  )
}
