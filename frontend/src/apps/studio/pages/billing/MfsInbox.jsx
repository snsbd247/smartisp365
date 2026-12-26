import { useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Alert, App, Button, Card, Col, DatePicker, Descriptions, Drawer, Form, Input, Row, Select, Space, Statistic, Tabs, Tag, Typography } from 'antd'
import { CheckOutlined, CloseOutlined, ExperimentOutlined, MobileOutlined, SettingOutlined, WarningOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import CustomerCell from './CustomerCell'

const WALLET_COLORS = { bkash: '#E2136E', nagad: '#F7941D', rocket: '#8C3494', upay: '#0F6CBD' }
const STATUS_COLORS = { new: 'gold', matched: 'processing', approved: 'success', rejected: 'error', duplicate: 'warning', ignored: 'default' }
const OPEN = ['new', 'matched']

export function WalletTag({ wallet }) {
  const { t } = useTranslation()
  if (!wallet) return '—'
  return <Tag color={WALLET_COLORS[wallet]}>{t(`bill.methods.${wallet}`, wallet)}</Tag>
}

// ফোন শেষ কখন SMS পাঠিয়েছে — ৬ ঘণ্টার বেশি চুপ থাকলে সতর্ক
function DeviceLine({ device }) {
  const { t } = useTranslation()
  const quiet = !device.last_seen_at || dayjs().diff(dayjs(device.last_seen_at), 'hour') >= 6
  return (
    <Tag icon={<MobileOutlined />} color={!device.is_active ? 'default' : quiet ? 'warning' : 'success'} style={{ marginBottom: 4 }}>
      {device.name} · {device.last_seen_at ? <DateText value={device.last_seen_at} /> : t('mfs.neverSeen')}
    </Tag>
  )
}

function Summary() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const { data } = useQuery({
    queryKey: ['studio', 'mfs-summary'],
    queryFn: async () => (await api.get('/studio/mfs/summary')).data.data,
    refetchInterval: 60_000,
  })
  const cards = [
    ['mfs.newCount', data?.new, t('mfs.newHelp')],
    ['mfs.matchedCount', data?.matched, t('mfs.matchedHelp')],
    ['mfs.approvedToday', data && money(data.approved_today.amount), data && t('online.countN', { n: data.approved_today.count })],
  ]
  return (
    <>
      {data && !data.devices.length && (
        <Alert
          type="info"
          showIcon
          title={t('mfs.noDevice')}
          description={t('mfs.noDeviceHelp')}
          action={
            can('settings.manage') && (
              <Button size="small" onClick={() => navigate('/studio/settings/gateways')}>
                {t('mfs.addDevice')}
              </Button>
            )
          }
          style={{ marginBottom: 16 }}
        />
      )}
      <Row gutter={[16, 16]} style={{ marginBottom: 16 }}>
        {cards.map(([label, value, sub]) => (
          <Col key={label} xs={12} md={6}>
            <Card size="small" style={{ height: '100%' }}>
              <Statistic title={t(label)} value={value ?? 0} loading={!data} />
              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                {sub}
              </Typography.Text>
            </Card>
          </Col>
        ))}
        <Col xs={24} md={6}>
          <Card size="small" title={t('mfs.devices')} style={{ height: '100%' }} styles={{ body: { padding: 12 } }}>
            {data?.devices.length ? data.devices.map((d) => <DeviceLine key={d.id} device={d} />) : <Typography.Text type="secondary">—</Typography.Text>}
          </Card>
        </Col>
      </Row>
    </>
  )
}

function ApproveDrawer({ message: sms, onClose }) {
  const { t } = useTranslation()
  return (
    <FormDrawer
      title={t('mfs.approveTitle')}
      submitText={t('mfs.approve')}
      initialValues={{ customer_id: sms.customer?.id }}
      onClose={onClose}
      onSubmit={(values) => api.post(`/studio/mfs/messages/${sms.id}/approve`, values)}
    >
      <Descriptions
        size="small"
        column={1}
        bordered
        style={{ marginBottom: 16 }}
        items={[
          { key: 'amount', label: t('bill.amount'), children: <b>{money(sms.amount)}</b> },
          { key: 'wallet', label: t('mfs.wallet'), children: <WalletTag wallet={sms.wallet} /> },
          { key: 'trx', label: 'TrxID', children: sms.trx_id },
          { key: 'from', label: t('mfs.from'), children: sms.from_number || '—' },
          { key: 'ref', label: 'Ref', children: sms.reference || '—' },
          { key: 'time', label: t('mfs.receivedAt'), children: <DateText value={sms.received_at} /> },
        ]}
      />
      {sms.note && <Alert type="warning" showIcon title={sms.note} style={{ marginBottom: 16 }} />}
      <Form.Item name="customer_id" label={t('mfs.customer')} extra={t('mfs.approveHelp')} rules={[{ required: true, message: t('mfs.pickCustomer') }]}>
        <CustomerSearchSelect initial={sms.customer} />
      </Form.Item>
    </FormDrawer>
  )
}

function RejectDrawer({ message: sms, onClose }) {
  const { t } = useTranslation()
  return (
    <FormDrawer
      title={t('mfs.rejectTitle')}
      submitText={t('mfs.rejectConfirm')}
      onClose={onClose}
      onSubmit={(values) => api.post(`/studio/mfs/messages/${sms.id}/reject`, values)}
    >
      <Typography.Paragraph>
        {money(sms.amount)} · <WalletTag wallet={sms.wallet} /> · {sms.trx_id}
      </Typography.Paragraph>
      <Form.Item name="note" label={t('mfs.rejectReason')} rules={[{ required: true, whitespace: true, message: t('mfs.rejectReasonRequired') }]}>
        <Input.TextArea rows={3} maxLength={500} placeholder={t('mfs.rejectHint')} />
      </Form.Item>
    </FormDrawer>
  )
}

// SMS টেস্টার: লেখা দিলে কী বোঝা গেল আর কোন কাস্টমারে মিলবে (কিছু জমা হয় না)
function Tester({ onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)

  async function check(values) {
    setBusy(true)
    try {
      setResult((await api.post('/studio/mfs/parse', values)).data)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const p = result?.data?.parsed
  return (
    <Drawer open title={t('mfs.tester')} onClose={onClose} size={480}>
      <Typography.Paragraph type="secondary">{t('mfs.testerHelp')}</Typography.Paragraph>
      <Form form={form} layout="vertical" onFinish={check} requiredMark={false}>
        <Form.Item name="text" label={t('mfs.smsText')} rules={[{ required: true, whitespace: true, message: t('mfs.smsTextRequired') }]}>
          <Input.TextArea rows={5} maxLength={2000} placeholder="You have received Tk 500.00 from 01XXXXXXXXX. Ref 000123. Fee Tk 0.00. Balance Tk 1,500.00. TrxID ABC123XYZ at …" />
        </Form.Item>
        <Form.Item name="sender" label={t('mfs.sender')} extra={t('mfs.senderHelp')}>
          <Input maxLength={50} placeholder="bKash / NAGAD / 16216" />
        </Form.Item>
        <Button type="primary" htmlType="submit" icon={<ExperimentOutlined />} loading={busy}>
          {t('mfs.check')}
        </Button>
      </Form>
      {result && !p && <Alert type="warning" showIcon title={result.message} style={{ marginTop: 16 }} />}
      {p && (
        <>
          <Descriptions
            size="small"
            column={1}
            bordered
            style={{ marginTop: 16 }}
            items={[
              { key: 'wallet', label: t('mfs.wallet'), children: <WalletTag wallet={p.wallet} /> },
              { key: 'kind', label: t('mfs.kind'), children: t(`mfs.kinds.${p.kind}`, p.kind) },
              { key: 'amount', label: t('bill.amount'), children: money(p.amount) },
              { key: 'trx', label: 'TrxID', children: p.trx_id },
              { key: 'from', label: t('mfs.from'), children: p.from_number || '—' },
              { key: 'ref', label: 'Ref', children: p.reference || '—' },
              {
                key: 'customer',
                label: t('mfs.customer'),
                children: result.data.customer ? (
                  <>
                    {`${result.data.customer.code} — ${result.data.customer.name}`}
                    <div style={{ fontSize: 12, color: '#607D8B' }}>{t(`mfs.matchBy.${result.data.match_by}`)}</div>
                  </>
                ) : (
                  t('mfs.noMatch')
                ),
              },
            ]}
          />
          {!result.data.trusted && <Alert type="error" showIcon title={t('mfs.untrusted')} style={{ marginTop: 12 }} />}
          {result.data.duplicate && <Alert type="warning" showIcon title={t('mfs.duplicateTrx')} style={{ marginTop: 12 }} />}
        </>
      )}
    </Drawer>
  )
}

function MessageTable({ open }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [filters, setFilters, view] = useFilters(open ? 'mfs-open' : 'mfs-log')
  const [approving, setApproving] = useState(null)
  const [rejecting, setRejecting] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const closeAnd = (setter) => () => {
    setter(null)
    queryClient.invalidateQueries({ queryKey: ['studio'] })
  }

  const columns = [
    {
      title: t('mfs.receivedAt'),
      dataIndex: 'received_at',
      render: (v, r) => (
        <>
          <DateText value={v} />
          {r.device && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.device}</div>}
        </>
      ),
    },
    {
      title: t('mfs.wallet'),
      dataIndex: 'wallet',
      render: (w, r) => (
        <>
          <WalletTag wallet={w} />
          {r.kind && <div style={{ fontSize: 12, color: '#607D8B' }}>{t(`mfs.kinds.${r.kind}`, r.kind)}</div>}
        </>
      ),
    },
    { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => (v ? <b>{money(v)}</b> : '—') },
    {
      title: 'TrxID',
      dataIndex: 'trx_id',
      render: (v, r) => (
        <>
          {v ? <Typography.Text copyable>{v}</Typography.Text> : '—'}
          <div style={{ fontSize: 12, color: '#607D8B' }}>
            {[r.from_number, r.reference && `Ref: ${r.reference}`].filter(Boolean).join(' · ')}
          </div>
        </>
      ),
    },
    {
      title: t('mfs.customer'),
      dataIndex: 'customer',
      render: (c, r) =>
        c ? (
          <>
            <CustomerCell customer={c} />
            <div style={{ fontSize: 12 }}>
              {r.match_by && <Tag style={{ marginTop: 2 }}>{t(`mfs.matchBy.${r.match_by}`)}</Tag>}
              {c.due > 0 && <Typography.Text type="danger">{`${t('bill.due')} ${money(c.due)}`}</Typography.Text>}
            </div>
          </>
        ) : (
          <Typography.Text type="secondary">{t('mfs.noMatch')}</Typography.Text>
        ),
    },
    {
      title: t('common.status'),
      dataIndex: 'status',
      render: (s, r) => (
        <>
          <Tag color={STATUS_COLORS[s]}>{t(`mfs.status.${s}`, s)}</Tag>
          {r.note && (
            <Typography.Paragraph
              type={s === 'rejected' ? 'secondary' : 'danger'}
              ellipsis={{ rows: 2, tooltip: r.note }}
              style={{ margin: '4px 0 0', fontSize: 12, maxWidth: 220 }}
            >
              {r.note.startsWith('সন্দেহজনক') && <WarningOutlined />} {r.note}
            </Typography.Paragraph>
          )}
          {r.payment && <div style={{ fontSize: 12 }}>{r.payment.receipt_no}</div>}
          {r.handler && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.handler}</div>}
        </>
      ),
    },
    can('billing.collect') && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, r) =>
        OPEN.includes(r.status) && (
          <Space>
            <Button size="small" type="primary" icon={<CheckOutlined />} onClick={() => setApproving(r)}>
              {t('mfs.approve')}
            </Button>
            <Button size="small" danger icon={<CloseOutlined />} onClick={() => setRejecting(r)}>
              {t('mfs.reject')}
            </Button>
          </Space>
        ),
    },
  ].filter(Boolean)

  return (
    <>
      <DataTable
        url="/studio/mfs/messages"
        queryKey={['studio', 'mfs-messages']}
        filters={{ ...filters, status: open ? 'open' : filters.status || 'all' }}
        view={view}
        columns={columns}
        refetchInterval={open ? 30_000 : undefined}
        expandable={{
          expandedRowRender: (r) => <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', fontSize: 13, maxWidth: 720 }}>{r.raw_text}</div>,
        }}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('mfs.searchHint')} style={{ width: 240 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            {!open && (
              <Select
                allowClear
                placeholder={t('common.status')}
                style={{ width: 150 }}
                value={filters.status}
                onChange={(status) => set({ status })}
                options={Object.keys(STATUS_COLORS).map((value) => ({ value, label: t(`mfs.status.${value}`) }))}
              />
            )}
            <Select
              allowClear
              placeholder={t('mfs.wallet')}
              style={{ width: 130 }}
              value={filters.wallet}
              onChange={(wallet) => set({ wallet })}
              options={Object.keys(WALLET_COLORS).map((value) => ({ value, label: t(`bill.methods.${value}`) }))}
            />
            {!open && (
              <DatePicker.RangePicker
                format="DD-MM-YYYY"
                value={rangeOf(filters)}
                onChange={(range) => set({ from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') })}
              />
            )}
          </>
        }
      />
      {approving && <ApproveDrawer message={approving} onClose={closeAnd(setApproving)} />}
      {rejecting && <RejectDrawer message={rejecting} onClose={closeAnd(setRejecting)} />}
    </>
  )
}

// Studio → বিলিং → পার্সোনাল bKash/Nagad: ফোনের SMS forwarder থেকে আসা "টাকা এসেছে" SMS — মিলিয়ে অনুমোদন
export default function MfsInbox() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [testing, setTesting] = useState(false)
  const tab = params.get('tab') === 'all' ? 'all' : 'open'

  return (
    <>
      <PageHeader
        title={t('menu.mfsInbox')}
        extra={
          <Space wrap>
            <Button icon={<ExperimentOutlined />} onClick={() => setTesting(true)}>
              {t('mfs.tester')}
            </Button>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => navigate('/studio/settings/gateways')}>
                {t('mfs.phonesAndSettings')}
              </Button>
            )}
          </Space>
        }
      />
      <Summary />
      <Tabs
        activeKey={tab}
        destroyOnHidden
        onChange={(key) => setParams(key === 'open' ? {} : { tab: key }, { replace: true })}
        items={[
          { key: 'open', label: t('mfs.openTab'), children: <MessageTable open /> },
          { key: 'all', label: t('mfs.allTab'), children: <MessageTable /> },
        ]}
      />
      {testing && <Tester onClose={() => setTesting(false)} />}
    </>
  )
}
