import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Alert, Button, Card, DatePicker, Input, Progress, Select, Space, Tabs, Tag, Typography } from 'antd'
import { CheckCircleOutlined, ClockCircleOutlined, CloseCircleOutlined, MessageOutlined, SendOutlined, SettingOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import Tiles from '@/components/Tiles'
import { num } from '@/utils/money'
import { rangeOf } from '@/utils/range'

const LOG_COLORS = { queued: 'default', sent: 'processing', delivered: 'success', failed: 'error', test: 'cyan' }
const TEMPLATE_KEYS = ['bill_created', 'payment_received', 'expiry_reminder', 'service_suspended', 'service_reactivated', 'ticket_created', 'ticket_resolved', 'bill_link', 'receipt_link', 'hotspot_code', 'otp']

export function LogStatus({ status }) {
  const { t } = useTranslation()
  return <Tag color={LOG_COLORS[status]}>{t(`sms.status.${status}`, status)}</Tag>
}

// SMS লগের টেবিল — এই পেজে ও কাস্টমার প্রোফাইলে (customerId দিলে শুধু তার)
export function SmsLogTable({ customerId, batchId, toolbar = true }) {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters(customerId || batchId ? null : 'sms-logs')
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const columns = [
    { title: t('audit.time'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
    !customerId && {
      title: t('sms.to'),
      dataIndex: 'to',
      render: (to, r) => (
        <>
          <div>{to}</div>
          {r.customer && <Link to={`/studio/customers/${r.customer.id}?tab=sms`}>{`${r.customer.name} (${r.customer.code})`}</Link>}
        </>
      ),
    },
    {
      title: t('sms.message'),
      dataIndex: 'body',
      render: (body, r) => (
        <div style={{ maxWidth: 420, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
          {body}
          <div style={{ fontSize: 12, color: '#607D8B' }}>
            {r.template_key ? t(`sms.templates.${r.template_key}`, r.template_key) : t('sms.manual')}
            {r.by && ` · ${r.by}`} · {t('sms.partsN', { n: r.parts })}
          </div>
        </div>
      ),
    },
    {
      title: t('common.status'),
      dataIndex: 'status',
      render: (status, r) => (
        <>
          <LogStatus status={status} />
          {status === 'delivered' && r.delivered_at && (
            <div style={{ fontSize: 12, color: '#607D8B' }}>
              <DateText value={r.delivered_at} />
            </div>
          )}
          {r.error && (
            <Typography.Paragraph type="danger" ellipsis={{ rows: 2, tooltip: r.error }} style={{ margin: '4px 0 0', fontSize: 12, maxWidth: 220 }}>
              {r.error}
            </Typography.Paragraph>
          )}
        </>
      ),
    },
  ].filter(Boolean)

  return (
    <DataTable
      title={t('sms.messages')}
      url="/studio/sms/logs"
      queryKey={['studio', 'sms-logs']}
      filters={{ ...filters, customer_id: customerId, batch_id: batchId }}
      view={view}
      columns={columns}
      toolbar={
        toolbar && (
          <>
            {!customerId && (
              <Input.Search allowClear placeholder={t('sms.searchHint')} style={{ width: 260 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            )}
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              value={filters.status}
              onChange={(v) => set({ status: v })}
              options={Object.keys(LOG_COLORS).map((value) => ({ value, label: t(`sms.status.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('sms.kind')}
              style={{ width: 190 }}
              value={filters.template_key}
              onChange={(v) => set({ template_key: v })}
              options={[{ value: 'manual', label: t('sms.manual') }, ...TEMPLATE_KEYS.map((value) => ({ value, label: t(`sms.templates.${value}`) }))]}
            />
            {!customerId && (
              <DatePicker.RangePicker
                format="DD-MM-YYYY"
                value={rangeOf(filters)}
                onChange={(range) => set({ from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') })}
              />
            )}
          </>
        )
      }
    />
  )
}

function Batches() {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [batch, setBatch] = useState(null)
  if (batch) {
    return (
      <>
        <Button onClick={() => setBatch(null)} style={{ marginBottom: 12 }}>
          ← {t('sms.allBatches')}
        </Button>
        <Card size="small" style={{ marginBottom: 12 }}>
          <div style={{ whiteSpace: 'pre-wrap' }}>{batch.body}</div>
        </Card>
        <SmsLogTable batchId={batch.id} />
      </>
    )
  }
  return (
    <DataTable
      title={t('sms.batches')}
      url="/studio/sms/batches"
      queryKey={['studio', 'sms-batches']}
      refetchInterval={10_000}
      columns={[
        { title: t('audit.time'), dataIndex: 'created_at', render: (v, b) => <><DateText value={v} /><div style={{ fontSize: 12, color: '#607D8B' }}>{b.by}</div></> },
        {
          title: t('sms.message'),
          dataIndex: 'body',
          render: (body) => (
            <Typography.Paragraph ellipsis={{ rows: 2 }} style={{ margin: 0, maxWidth: 380 }}>
              {body}
            </Typography.Paragraph>
          ),
        },
        {
          title: t('sms.progress'),
          dataIndex: 'total',
          render: (total, b) => (
            <div style={{ minWidth: 180 }}>
              <Progress percent={Math.round(((b.sent + b.failed) / Math.max(1, total)) * 100)} size="small" status={b.status === 'cancelled' ? 'exception' : undefined} />
              <div style={{ fontSize: 12 }}>
                {t('sms.batchCounts', { total, sent: b.sent, failed: b.failed })}
                {b.delivered > 0 && ` · ${t('sms.batchCountsDelivered', { delivered: b.delivered })}`}
              </div>
            </div>
          ),
        },
        { title: t('common.status'), dataIndex: 'status', render: (s) => <Tag color={{ done: 'success', cancelled: 'default', sending: 'processing', queued: 'gold' }[s]}>{t(`sms.batchStatus.${s}`, s)}</Tag> },
        {
          title: t('common.actions'),
          key: 'actions',
          render: (_, b) => (
            <>
              <Button size="small" type="link" onClick={() => setBatch(b)}>
                {t('sms.details')}
              </Button>
              {['queued', 'sending'].includes(b.status) && (
                <Button
                  size="small"
                  danger
                  type="link"
                  onClick={() =>
                    confirm({ title: t('sms.cancelBatch'), content: t('sms.cancelBatchHelp'), request: () => api.post(`/studio/sms/batches/${b.id}/cancel`) })
                  }
                >
                  {t('common.cancel')}
                </Button>
              )}
            </>
          ),
        },
      ]}
    />
  )
}

function Summary() {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: ['studio', 'sms-summary'],
    queryFn: async () => (await api.get('/studio/sms/summary')).data.data,
    refetchInterval: 60_000,
  })
  const n = (period, status) => data?.[period]?.[status]?.count ?? 0
  const parts = (period) => Object.values(data?.[period] ?? {}).reduce((sum, s) => sum + s.parts, 0)
  return (
    <>
      {data && !data.live && <Alert type="warning" showIcon title={t('sms.testMode')} style={{ marginBottom: 16 }} />}
      <Tiles
        min={210}
        items={[
          { label: t('sms.todaySent'), value: data && n('today', 'sent') + n('today', 'test') + n('today', 'delivered'), icon: SendOutlined, color: 'green' },
          { label: t('sms.todayDelivered'), value: data && n('today', 'delivered'), icon: CheckCircleOutlined, color: 'purple' },
          { label: t('sms.todayFailed'), value: data && n('today', 'failed'), tone: n('today', 'failed') ? 'bad' : '', icon: CloseCircleOutlined, color: 'red' },
          { label: t('sms.todayQueued'), value: data && n('today', 'queued'), icon: ClockCircleOutlined, color: 'orange' },
          { label: t('sms.monthParts'), value: data && num(parts('month')), icon: MessageOutlined, color: 'blue' },
        ]}
      />
    </>
  )
}

// Studio → SMS লগ: সারাংশ, সব SMS (অটো ও হাতে পাঠানো), বাল্কের অগ্রগতি
export default function SmsLogs() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'batches' ? 'batches' : 'messages'

  return (
    <>
      <PageHeader
        title={t('menu.smsLogs')}
        extra={
          <Space wrap>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => navigate('/studio/settings/sms')}>
                {t('menu.smsSettings')}
              </Button>
            )}
            {can('sms.send') && (
              <Button type="primary" icon={<SendOutlined />} onClick={() => navigate('/studio/sms/send')}>
                {t('menu.smsSend')}
              </Button>
            )}
          </Space>
        }
      />
      <Summary />
      <Tabs
        activeKey={tab}
        destroyOnHidden
        onChange={(key) => setParams(key === 'messages' ? {} : { tab: key }, { replace: true })}
        items={[
          { key: 'messages', label: t('sms.messages'), children: <SmsLogTable /> },
          { key: 'batches', label: t('sms.batches'), children: <Batches /> },
        ]}
      />
    </>
  )
}
