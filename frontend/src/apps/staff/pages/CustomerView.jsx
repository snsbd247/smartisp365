import { Suspense, lazy, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Alert, App, Button, Card, Descriptions, Empty, Form, Input, InputNumber, Radio, Result, Skeleton, Space, Tag, Typography } from 'antd'
import { ArrowLeftOutlined, DollarOutlined, PhoneOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import dayjs from 'dayjs'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import OnlineTag from '@/components/OnlineTag'
import OnuLive from '@/components/OnuLive'
import OnuSignal, { OnuStatus } from '@/components/OnuSignal'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import ReceiptModal from '@/apps/studio/pages/billing/ReceiptModal'
import RowList from '../components/RowList'
import { useMyStock } from '../useMyStock'
import { InstallForm } from './MyStock'

// ম্যাপের কোড আলাদা ফাইলে, শুধু দরকারে নামে
const CustomerPlace = lazy(() => import('../components/CustomerPlace'))

const METHODS = ['cash', 'bkash', 'nagad']

// স্টাফ → কাস্টমার: তথ্য, কানেকশন, বকেয়া বিল, বিল নেওয়া (কালেক্টর/ফিল্ড স্টাফ) ও রসিদ
export default function CustomerView() {
  const { id } = useParams()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [collecting, setCollecting] = useState(false)
  const [installing, setInstalling] = useState(false)
  const { data: stock } = useMyStock()
  const [receipt, setReceipt] = useState(null)
  const { data: c, error } = useQuery({ queryKey: ['staff', 'customer', id], queryFn: async () => (await api.get(`/staff/customers/${id}`)).data.data })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
  if (!c) return <Skeleton active />

  return (
    <>
      <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate(-1)} style={{ marginBottom: 8, paddingInline: 0 }}>
        {t('common.backHome')}
      </Button>
      <Card styles={{ body: { padding: 16 } }}>
        <Space wrap size={6}>
          <Typography.Title level={4} style={{ margin: 0 }}>
            {c.name}
          </Typography.Title>
          <StatusTag status={c.status} />
        </Space>
        <div style={{ color: '#607D8B' }}>{[c.code, c.area, c.zone].filter(Boolean).join(' · ')}</div>
        <div style={{ margin: '8px 0' }}>{c.address}</div>
        <Space wrap>
          {[c.mobile, c.alt_mobile].filter(Boolean).map((m) => (
            <Button key={m} icon={<PhoneOutlined />} href={`tel:${m}`}>
              {m}
            </Button>
          ))}
        </Space>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 16, fontSize: 18 }}>
          <span>{t(c.balance < 0 ? 'bill.advance' : 'bill.due')}</span>
          <Balance value={c.balance} strong />
        </div>
        {c.can_collect && !collecting && (
          <Button type="primary" size="large" block icon={<DollarOutlined />} style={{ marginTop: 12 }} onClick={() => setCollecting(true)}>
            {t('bill.collect')}
          </Button>
        )}
        {stock?.items.length > 0 && !installing && (
          <Button size="large" block icon={<ToolOutlined />} style={{ marginTop: 8 }} onClick={() => setInstalling(true)}>
            {t('inv.staffInstall')}
          </Button>
        )}
      </Card>

      {installing && <InstallForm customer={c} onDone={() => setInstalling(false)} />}

      {collecting && (
        <CollectForm
          customer={c}
          onDone={(paymentId) => {
            setCollecting(false)
            if (paymentId) setReceipt(paymentId)
          }}
        />
      )}

      <Card title={t('staff.openBills')} style={{ marginTop: 16 }} styles={{ body: { padding: c.open_invoices.length ? 0 : 16 } }}>
        {c.open_invoices.length === 0 ? (
          <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('staff.noDue')} />
        ) : (
          <RowList
            items={c.open_invoices}
            render={(inv) => (
              <>
                <div>
                  <div>{inv.number}</div>
                  <div style={{ fontSize: 12, color: '#607D8B' }}>
                    {inv.period_start ? (
                      <>
                        <DateText value={inv.period_start} withTime={false} /> — <DateText value={inv.period_end} withTime={false} />
                      </>
                    ) : (
                      <DateText value={inv.created_at} withTime={false} />
                    )}
                  </div>
                </div>
                <Typography.Text strong type="danger">
                  {money(inv.due)}
                </Typography.Text>
              </>
            )}
          />
        )}
      </Card>

      <Card title={t('cust.connections')} style={{ marginTop: 16 }}>
        {c.services.length === 0 ? (
          <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} />
        ) : (
          c.services.map((s) => (
            <Descriptions
              key={s.id}
              size="small"
              column={1}
              style={{ marginBottom: 8 }}
              items={[
                { key: 'p', label: t('cust.package'), children: s.package },
                { key: 'u', label: t('cust.username'), children: s.username ? <span className="latin">{s.username}</span> : '—' },
                {
                  key: 's',
                  label: t('common.status'),
                  children: (
                    <Space size={4} wrap>
                      <StatusTag status={s.status} />
                      <OnlineTag online={s.is_online} />
                      {s.temp_extend_until && <Tag color="orange">{t('bill.tempUntil', { date: dayjs(s.temp_extend_until).format('DD-MM-YYYY') })}</Tag>}
                    </Space>
                  ),
                },
                { key: 'f', label: t('cust.monthlyFee'), children: money(s.fee) },
                { key: 'e', label: t('cust.expiry'), children: <DateText value={s.expiry_at} /> },
                s.onu && {
                  key: 'o',
                  label: t('olt.signal'),
                  children: (
                    <div>
                      <Space size={8} wrap style={{ marginBottom: 8 }}>
                        <OnuStatus status={s.onu.status} />
                        <OnuSignal onu={s.onu} strong />
                      </Space>
                      <OnuLive url={`/staff/services/${s.id}/onu/${s.onu.id}/live`} />
                    </div>
                  ),
                },
              ].filter(Boolean)}
            />
          ))
        )}
      </Card>

      <Suspense fallback={null}>
        <CustomerPlace customer={c} />
      </Suspense>

      {c.recent_payments.length > 0 && (
        <Card title={t('staff.recentPayments')} style={{ marginTop: 16 }} styles={{ body: { padding: 0 } }}>
          <RowList
            items={c.recent_payments}
            render={(p) => (
              <>
                <div>
                  <div>{p.receipt_no}</div>
                  <div style={{ fontSize: 12, color: '#607D8B' }}>
                    <DateText value={p.paid_at} /> · {t(`bill.methods.${p.method}`, p.method)}
                  </div>
                </div>
                <strong>{money(p.amount)}</strong>
              </>
            )}
          />
        </Card>
      )}
      {receipt && <ReceiptModal id={receipt} url={`/staff/payments/${receipt}`} onClose={() => setReceipt(null)} />}
    </>
  )
}

// মোবাইলে ড্রয়ারের বদলে পেজের ভেতরেই ফর্ম
function CollectForm({ customer, onDone }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const method = Form.useWatch('method', form)

  async function submit(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post(`/staff/customers/${customer.id}/payments`, values)
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['staff'] })
      onDone(res.data.data.id)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card title={t('bill.collect')} style={{ marginTop: 16 }}>
      <Form form={form} layout="vertical" initialValues={{ amount: customer.balance > 0 ? customer.balance : undefined, method: 'cash' }} onFinish={submit} autoComplete="off">
        <Form.Item name="amount" label={t('bill.amount')} extra={t('bill.amountHelp')} rules={[{ required: true, message: t('login.required') }]}>
          <InputNumber min={1} precision={2} prefix="৳" size="large" inputMode="decimal" style={{ width: '100%' }} />
        </Form.Item>
        <Form.Item name="method" label={t('bill.method')}>
          <Radio.Group optionType="button" buttonStyle="solid" size="large" options={METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
        </Form.Item>
        {method && method !== 'cash' && (
          <Form.Item name="reference" label={t('bill.trxId')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
            <Input size="large" maxLength={100} />
          </Form.Item>
        )}
        <Form.Item name="note" label={t('cust.notes')}>
          <Input maxLength={500} />
        </Form.Item>
        <Alert type="info" showIcon title={t('bill.collect')} description={`${customer.name} (${customer.code})`} style={{ marginBottom: 16 }} />
        <Space style={{ display: 'flex' }}>
          <Button size="large" onClick={() => onDone(null)}>
            {t('common.cancel')}
          </Button>
          <Button type="primary" size="large" htmlType="submit" loading={saving} style={{ flex: 1 }}>
            {t('bill.collectSubmit')}
          </Button>
        </Space>
      </Form>
    </Card>
  )
}
