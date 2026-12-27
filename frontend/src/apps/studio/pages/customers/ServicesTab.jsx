import { useEffect, useState } from 'react'
import { App, Button, Card, Descriptions, Empty, Form, Input, InputNumber, Space, Tag, Typography } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import OnlineTag from '@/components/OnlineTag'
import StatusTag from '@/components/StatusTag'
import TypeTag from '@/components/TypeTag'
import TraceButton from '@/components/gis/TraceButton'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useRouters } from '@/hooks/useRouters'
import { money, speed } from '@/utils/money'
import ServiceNetwork from '../network/ServiceNetwork'
import ServiceOnu from '../network/ServiceOnu'
import ServiceDrawer from './ServiceDrawer'

// প্রোফাইল → কানেকশন
export default function ServicesTab({ customer, openNew, onOpened }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { modal } = App.useApp()
  const { run, confirm } = useAction()
  const [editing, setEditing] = useState(openNew ? {} : null) // {} = নতুন
  const [expiry, setExpiry] = useState(null)
  const [temp, setTemp] = useState(null)
  const { data: options } = useCustomerOptions()
  const { data: routers } = useRouters()
  const maxTempDays = options?.billing?.temp_extend_max_days || 0
  const manage = can('customers.manage')
  // অস্থায়ী মেয়াদ: বিল নেয় এমন ইউজার; বিল দেওয়ার আগে একবার, আবার দিতে billing.manage
  const canTemp = (s) =>
    maxTempDays > 0 &&
    can('billing.collect') &&
    !['free', 'left'].includes(customer.status) &&
    s.expiry_at &&
    s.status !== 'disabled' &&
    s.suspend_reason !== 'manual' &&
    !s.temp_extend_until &&
    (!s.temp_extend_used || can('billing.manage'))
  const canAdd = manage && customer.status !== 'left'

  // ?connect=1 একবার কাজে লাগার পর URL থেকে সরে যায়, না হলে রিফ্রেশে আবার খুলত
  useEffect(() => {
    if (openNew) onOpened()
  }, [openNew]) // eslint-disable-line react-hooks/exhaustive-deps

  async function showPassword(service) {
    const res = await run(() => api.get(`/studio/services/${service.id}/password`))
    if (res) modal.info({ title: service.username, content: <Typography.Text copyable>{res.data.data.password || '—'}</Typography.Text>, okText: t('common.close') })
  }

  const setStatus = (service, status) =>
    confirm({
      title: t(status === 'active' ? 'cust.activateConfirm' : 'cust.suspendConfirm', { name: service.username || service.package }),
      danger: status !== 'active',
      request: () => api.put(`/studio/services/${service.id}/status`, { status }),
    })

  const add = canAdd && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
      {t('cust.addConnection')}
    </Button>
  )

  return (
    <>
      {customer.services.length === 0 ? (
        <Card>
          <Empty description={t('cust.noConnection')}>{add}</Empty>
        </Card>
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          {customer.services.map((s) => (
            <Card
              key={s.id}
              title={
                <Space wrap>
                  {s.package}
                  <TypeTag type={s.connection_type} />
                  <StatusTag status={s.status} />
                  <OnlineTag online={s.is_online} />
                  {s.suspend_reason && <Typography.Text type="danger">{t(`cust.suspendReason.${s.suspend_reason}`)}</Typography.Text>}
                  {s.temp_extend_until && <Tag color="orange">{t('bill.tempUntil', { date: dayjs(s.temp_extend_until).format('DD-MM-YYYY') })}</Tag>}
                </Space>
              }
            >
              <Descriptions
                size="small"
                column={{ xs: 1, md: 2, xl: 3 }}
                items={[
                  ['cust.username', s.username && <span className="latin">{s.username}</span>],
                  ['pkg.speed', s.speed.map(speed).join(' / ')],
                  ['cust.expiry', <DateText key="e" value={s.expiry_at} />],
                  ['cust.monthlyFee', `${money(s.fee)}${s.discount ? ` (${t('bill.discount')} ${money(s.discount)})` : ''}`],
                  ['cust.ip', s.ip_address],
                  ['cust.mac', s.mac_address],
                  ['cust.billingDay', s.billing_day],
                  ['cust.graceDays', s.grace_days],
                ].map(([label, value]) => ({ key: label, label: t(label), children: value || '—' }))}
              />
              {routers?.length > 0 && <ServiceNetwork service={s} />}
              <ServiceOnu service={s} />
              <Space wrap style={{ marginTop: 12 }}>
                {can('gis.view') && <TraceButton service={s} />}
                {manage && <Button onClick={() => setEditing(s)}>{t('common.edit')}</Button>}
                {manage && s.username && <Button onClick={() => showPassword(s)}>{t('cust.showPassword')}</Button>}
                {can('billing.manage') && customer.status !== 'free' && customer.status !== 'left' && (
                  <>
                    <Button onClick={() => run(() => api.post(`/studio/services/${s.id}/invoice`))}>{t('cust.nextInvoice')}</Button>
                    <Button onClick={() => setExpiry(s)}>{t('cust.changeExpiry')}</Button>
                  </>
                )}
                {canTemp(s) && <Button onClick={() => setTemp(s)}>{t('bill.tempExtend')}</Button>}
                {manage && s.status === 'active' && (
                  <Button danger onClick={() => setStatus(s, 'suspended')}>
                    {t('cust.suspend')}
                  </Button>
                )}
                {manage && s.status === 'suspended' && <Button onClick={() => setStatus(s, 'active')}>{t('cust.activate')}</Button>}
                {manage && (
                  <Button
                    danger
                    type="text"
                    onClick={() =>
                      confirm({
                        title: t('cust.deleteConnection', { name: s.username || s.package }),
                        content: t('trash.note'),
                        okText: t('common.delete'),
                        request: () => api.delete(`/studio/services/${s.id}`),
                      })
                    }
                  >
                    {t('common.delete')}
                  </Button>
                )}
              </Space>
            </Card>
          ))}
          {add}
        </Space>
      )}
      {editing && <ServiceDrawer customer={customer} service={editing} onClose={() => setEditing(null)} />}
      {expiry && <ExpiryDrawer service={expiry} onClose={() => setExpiry(null)} />}
      {temp && <TempExtendDrawer service={temp} max={maxTempDays} onClose={() => setTemp(null)} />}
    </>
  )
}

// কাস্টমার কয়েক দিনের মধ্যে বিল দেবে বলেছে: এই কদিন লাইন চালু, না দিলে আবার বন্ধ (BillingService::tempExtend)
function TempExtendDrawer({ service, max, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={`${t('bill.tempExtend')} — ${service.username || service.package}`}
      initialValues={{ days: Math.min(2, max) }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/services/${service.id}/temp-extend`, values)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Typography.Paragraph type="secondary">{t('bill.tempExtendHelp')}</Typography.Paragraph>
      <Form.Item name="days" label={t('bill.days')} rules={[{ required: true, message: t('login.required') }]}>
        <InputNumber min={1} max={max} precision={0} style={{ width: 160 }} />
      </Form.Item>
      <Form.Item name="reason" label={t('bill.reason')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={2} maxLength={200} />
      </Form.Item>
    </FormDrawer>
  )
}

function ExpiryDrawer({ service, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('cust.changeExpiry')}
      initialValues={{ expiry_date: service.expiry_at }}
      onClose={onClose}
      onSubmit={async ({ expiry_date }) => {
        const res = await api.put(`/studio/services/${service.id}/expiry`, { expiry_date: dayjs(expiry_date).format('YYYY-MM-DD') })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Typography.Paragraph type="secondary">{t('cust.changeExpiryHelp')}</Typography.Paragraph>
      <DateField name="expiry_date" label={t('cust.expiry')} allowClear={false} rules={[{ required: true, message: t('login.required') }]} />
    </FormDrawer>
  )
}
