import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Col, Form, Input, InputNumber, Row, Select, Space, Tabs, Tag, Typography } from 'antd'
import { PlusOutlined, PrinterOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import { useAction } from '@/hooks/useAction'
import { useCompany } from '@/hooks/useCompany'
import { useFilters } from '@/hooks/useFilters'
import { withNulls } from '@/utils/form'
import { money, speed } from '@/utils/money'
import { RouterSelect, SyncTag } from './shared'
import { term } from '@/utils/bangla'

const URL = '/studio/network'
const COLORS = { unused: 'default', sold: 'processing', active: 'success', expired: 'default', disabled: 'error' }

// Studio → নেটওয়ার্ক → Hotspot ভাউচার
export default function Vouchers() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const manage = can('network.manage')
  const [open, setOpen] = useState(null) // { type, batch }
  const [tab, setTab] = useState('batches')
  const [batch, setBatch] = useState(null)
  const validity = (p) => `${p.validity} ${t(`pkg.units.${p.validity_unit}`)}`

  const batches = (
    <DataTable
      title={t('net.batches')}
      url={`${URL}/voucher-batches`}
      queryKey={['studio', 'voucher-batches']}
      columns={[
        { title: '#', dataIndex: 'id' },
        {
          title: t('cust.package'),
          dataIndex: 'package',
          render: (p, b) => (
            <>
              <strong>{p.name}</strong>
              <div style={{ fontSize: 12 }}>{[validity(p), money(b.price), b.note].filter(Boolean).join(' · ')}</div>
            </>
          ),
        },
        { title: t('net.router'), dataIndex: 'router' },
        { title: t('net.quantity'), dataIndex: 'quantity', align: 'right' },
        {
          title: t('common.status'),
          key: 'counts',
          render: (_, b) => (
            <Space size={[0, 4]} wrap style={{ maxWidth: 320 }}>
              {Object.entries(b.counts)
                .filter(([, n]) => n > 0)
                .map(([status, n]) => (
                  <Tag key={status} color={COLORS[status]}>
                    {t(`net.voucherStatus.${status}`)}: {n}
                  </Tag>
                ))}
              {b.unsynced_count > 0 && <Tag color="warning">{t('net.notInRouter', { n: b.unsynced_count })}</Tag>}
            </Space>
          ),
        },
        {
          title: t('net.createdAt'),
          dataIndex: 'created_at',
          render: (v, b) => (
            <>
              <DateText value={v} />
              <div style={{ fontSize: 12 }}>{b.creator}</div>
            </>
          ),
        },
        {
          title: '',
          key: 'actions',
          render: (_, b) => (
            <Space>
              <Button
                size="small"
                onClick={() => {
                  setBatch(b.id)
                  setTab('list')
                }}
              >
                {t('net.seeCodes')}
              </Button>
              {manage && b.counts.unused + b.counts.sold > 0 && (
                <Button size="small" icon={<PrinterOutlined />} onClick={() => setOpen({ type: 'print', batch: b })}>
                  {t('common.print')}
                </Button>
              )}
              {can('billing.collect') && b.counts.unused > 0 && (
                <Button size="small" type="primary" onClick={() => setOpen({ type: 'sell', batch: b })}>
                  {t('net.sell')}
                </Button>
              )}
            </Space>
          ),
        },
      ]}
    />
  )

  return (
    <>
      <PageHeader
        title={t('menu.vouchers')}
        extra={
          <Space wrap>
            {can('customers.view') && (
              <Link to="/studio/customers?status=hotspot">
                <Button>{t('hotspot.customers')}</Button>
              </Link>
            )}
            {manage && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setOpen({ type: 'new' })}>
                {t('net.newVouchers')}
              </Button>
            )}
          </Space>
        }
      />
      <Tabs
        activeKey={tab}
        onChange={(key) => {
          setTab(key)
          setBatch(null)
        }}
        destroyOnHidden
        items={[
          { key: 'batches', label: t('net.batches'), children: batches },
          { key: 'list', label: t('net.allCodes'), children: <CodeList key={batch} batch={batch} validity={validity} manage={manage} /> },
          { key: 'sales', label: t('net.sales'), children: <Sales /> },
        ]}
      />
      {open?.type === 'new' && <NewDrawer validity={validity} onClose={() => setOpen(null)} />}
      {open?.type === 'sell' && <SellDrawer batch={open.batch} onClose={() => setOpen(null)} />}
      {open?.type === 'print' && <PrintCards batch={open.batch} validity={validity} onClose={() => setOpen(null)} />}
    </>
  )
}

function CodeList({ batch, validity, manage }) {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [f, setF, view] = useFilters(batch ? null : 'hotspot-vouchers', { batch_id: batch ?? undefined })
  const set = (changes) => setF((old) => ({ ...old, ...changes }))
  return (
    <DataTable
      title={t('net.allCodes')}
      url={`${URL}/vouchers`}
      queryKey={['studio', 'vouchers']}
      filters={f}
      view={view}
      toolbar={
        <>
          <Input.Search allowClear placeholder={t('net.searchCode')} style={{ width: 260 }} defaultValue={f.search} onSearch={(search) => set({ search: search.trim() })} />
          <Select allowClear placeholder={t('common.status')} style={{ width: 150 }} value={f.status} onChange={(status) => set({ status })} options={Object.keys(COLORS).map((value) => ({ value, label: t(`net.voucherStatus.${value}`) }))} />
          <RouterSelect aria-label={t('net.router')} value={f.router_id} onChange={(router_id) => set({ router_id })} />
          {f.batch_id && (
            <Tag closable onClose={() => set({ batch_id: undefined })} style={{ alignSelf: 'center' }}>
              {t('net.batchN', { n: f.batch_id })}
            </Tag>
          )}
        </>
      }
      columns={[
        { title: t('net.code'), dataIndex: 'code', render: (v) => <Typography.Text strong copyable style={{ fontFamily: 'monospace' }}>{v}</Typography.Text> },
        { title: t('cust.package'), dataIndex: 'package', render: (p, v) => `${p.name} · ${validity(p)} · ${money(v.price)}` },
        { title: t('common.status'), dataIndex: 'status', render: (v) => <Tag color={COLORS[v]}>{t(`net.voucherStatus.${v}`)}</Tag> },
        { title: t('net.router'), dataIndex: 'router', render: (r, v) => <Space size={4}>{r}{v.sync_status !== 'synced' && <SyncTag status={v.sync_status} error={v.sync_error} />}</Space> },
        { title: t('net.sale'), dataIndex: 'sale', render: (s) => (s ? [s.sale_no, s.buyer_name, s.buyer_mobile].filter(Boolean).join(' · ') : '—') },
        { title: t('net.activatedAt'), dataIndex: 'activated_at', render: (v) => (v ? <DateText value={v} /> : '—') },
        { title: t('net.expiresAt'), dataIndex: 'expires_at', render: (v) => (v ? <DateText value={v} /> : '—') },
        manage && {
          title: '',
          key: 'actions',
          render: (_, v) =>
            ['unused', 'sold', 'active'].includes(v.status) && (
              <Button size="small" danger type="text" onClick={() => confirm({ title: t('net.disableVoucher', { code: v.code }), content: t('net.disableVoucherHelp'), request: () => api.post(`${URL}/vouchers/${v.id}/disable`) })}>
                {t('net.disable')}
              </Button>
            ),
        },
      ].filter(Boolean)}
    />
  )
}

function BuyerName({ sale }) {
  const text = [sale.buyer_name, sale.buyer_mobile].filter(Boolean).join(' · ') || '—'
  return sale.customer ? (
    <>
      {text} (<Link to={`/studio/customers/${sale.customer.id}`}>{sale.customer.code}</Link>)
    </>
  ) : (
    text
  )
}

function Sales() {
  const { t } = useTranslation()
  return (
    <DataTable
      title={t('net.sales')}
      url={`${URL}/voucher-sales`}
      queryKey={['studio', 'voucher-sales']}
      columns={[
        { title: t('net.saleNo'), dataIndex: 'sale_no' },
        { title: t('net.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
        { title: t('cust.package'), dataIndex: 'package' },
        { title: t('net.quantity'), dataIndex: 'quantity', align: 'right' },
        { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: money },
        { title: t('net.method'), dataIndex: 'method', render: (v, s) => <Space size={4}>{t(`bill.methods.${v}`, v)}{s.online && <Tag color="blue">{t('net.onlineSale')}</Tag>}</Space> },
        { title: t('net.buyer'), key: 'buyer', render: (_, s) => <BuyerName sale={s} /> },
        { title: t('net.soldBy'), dataIndex: 'creator', render: (v) => v || '—' },
      ]}
    />
  )
}

function useVoucherOptions() {
  return useQuery({ queryKey: ['studio', 'voucher-options'], queryFn: async () => (await api.get(`${URL}/vouchers/options`)).data.data })
}

function NewDrawer({ validity, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data } = useVoucherOptions()
  if (!data) return null
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={t('net.newVouchers')}
      submitText={t('net.make')}
      initialValues={{ quantity: 50, router_id: data.routers.length === 1 ? data.routers[0].id : undefined }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`${URL}/voucher-batches`, withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      {data.packages.length === 0 && <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('net.noVoucherPackage')} />}
      <Form.Item name="package_id" label={t('cust.package')} rules={required}>
        <Select options={data.packages.map((p) => ({ value: p.id, label: `${p.name} — ${validity(p)} — ${money(p.price)}` }))} />
      </Form.Item>
      <Form.Item name="router_id" label={t('net.router')} rules={required}>
        <Select options={data.routers.map((r) => ({ value: r.id, label: r.name }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={['router_id']}>
        {({ getFieldValue }) => data.routers.find((r) => r.id === getFieldValue('router_id'))?.mode === 'monitor' && <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('net.voucherMonitor')} />}
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="quantity" label={t('net.quantity')} rules={required}>
            <InputNumber min={1} max={1000} precision={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="prefix" label={t('net.prefix')} extra={t('net.prefixHelp')}>
            <Input maxLength={6} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="note" label={t('cust.notes')}>
        <Input maxLength={300} />
      </Form.Item>
    </FormDrawer>
  )
}

function SellDrawer({ batch, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={`${t('net.sell')} — ${batch.package.name}`}
      initialValues={{ quantity: Math.min(10, batch.counts.unused), method: 'cash' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`${URL}/voucher-sales`, { ...withNulls(values), batch_id: batch.id })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('net.unsoldLeft', { n: batch.counts.unused, price: money(batch.price) })} />
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="quantity" label={t('net.quantity')} rules={required}>
            <InputNumber min={1} max={batch.counts.unused} precision={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item noStyle dependencies={['quantity']}>
            {({ getFieldValue }) => (
              <Form.Item name="amount" label={t('net.amountTaken')} extra={t('net.amountTakenHelp')}>
                <InputNumber min={0} precision={2} prefix="৳" placeholder={String((getFieldValue('quantity') || 0) * batch.price)} style={{ width: '100%' }} />
              </Form.Item>
            )}
          </Form.Item>
        </Col>
      </Row>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="method" label={t('net.method')} rules={required}>
            <Select options={['cash', 'bkash', 'nagad', 'bank'].map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <MoneyAccountField />
        </Col>
      </Row>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="buyer_name" label={t('net.buyer')}>
            <Input maxLength={100} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="buyer_mobile" label={t('net.mobile')}>
            <Input maxLength={20} inputMode="tel" />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="note" label={t('cust.notes')}>
        <Input maxLength={300} />
      </Form.Item>
    </FormDrawer>
  )
}

// কেটে বিক্রি করার কার্ড: A4 এ এক সারিতে ৩টা
function PrintCards({ batch, validity, onClose }) {
  const { t } = useTranslation()
  const company = useCompany()
  const { data, error } = useQuery({ queryKey: ['studio', 'voucher-print', batch.id], queryFn: async () => (await api.get(`${URL}/voucher-batches/${batch.id}/print`)).data.data, staleTime: 0 })
  return (
    <PrintModal title={`${t('net.printCards')} — ${batch.package.name}`} loading={!data} error={error} width={820} header={false} onClose={onClose}>
      {data && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 8 }}>
          {data.codes.map((code) => (
            <div key={code} style={{ border: '1px dashed #90A4AE', borderRadius: 6, padding: '8px 6px', textAlign: 'center', breakInside: 'avoid' }}>
              <div style={{ fontWeight: 700 }}>{[company.name, data.package.name].filter(Boolean).join(' · ')}</div>
              <div style={{ fontFamily: 'monospace', fontSize: 18, fontWeight: 700, letterSpacing: 1, margin: '4px 0' }}>{code}</div>
              <div style={{ fontSize: 12 }}>
                {[validity(data.package), speed(data.package.download_kbps), data.package.data_limit_mb && `${data.package.data_limit_mb} ${term('MB')}`, money(data.price)].filter(Boolean).join(' · ')}
              </div>
            </div>
          ))}
        </div>
      )}
    </PrintModal>
  )
}
