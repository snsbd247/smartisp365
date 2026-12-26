import { useEffect, useState } from 'react'
import { App, Button, Card, Col, Descriptions, Empty, Form, Input, InputNumber, Radio, Row, Select, Space, Tag, Typography } from 'antd'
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
import TraceButton from '@/components/gis/TraceButton'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useRouters } from '@/hooks/useRouters'
import { withNulls } from '@/utils/form'
import { money, speed } from '@/utils/money'
import ServiceNetwork from '../network/ServiceNetwork'
import ServiceOnu from '../network/ServiceOnu'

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
                  <Tag>{t(`pkg.types.${s.connection_type}`)}</Tag>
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
                  ['cust.username', s.username],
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

function ServiceDrawer({ customer, service, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  if (!options) return null
  const isNew = !service.id

  async function submit(values) {
    const body = withNulls(values)
    const res = isNew ? await api.post(`/studio/customers/${customer.id}/services`, body) : await api.put(`/studio/services/${service.id}`, body)
    queryClient.invalidateQueries()
    return res
  }

  return (
    <FormDrawer
      title={isNew ? t('cust.addConnection') : `${t('common.edit')} — ${service.username || service.package}`}
      initialValues={
        isNew
          ? { start_date: dayjs().format('YYYY-MM-DD'), first_bill: 'full', discount: 0, otc: 0, grace_days: options.billing.default_grace_days }
          : service
      }
      onSubmit={submit}
      onClose={onClose}
    >
      <ServiceFields customer={customer} service={service} options={options} />
    </FormDrawer>
  )
}

function ServiceFields({ customer, service, options }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: routers } = useRouters()
  const isNew = !service.id
  const packageId = Form.useWatch('package_id', form)
  const pkg = options.packages.find((p) => p.id === packageId)
  const firstBill = Form.useWatch('first_bill', form)
  const type = pkg?.connection_type
  const login = type === 'pppoe' || type === 'hotspot'
  const billed = customer.status !== 'free'
  const required = [{ required: true, message: t('login.required') }]

  return (
    <>
      <Form.Item name="package_id" label={t('cust.package')} extra={!isNew && t('cust.packageChangeHelp')} rules={required}>
        <Select
          showSearch={{ optionFilterProp: 'label' }}
          options={options.packages
            .filter((p) => (p.status === 'active' && p.validity_unit !== 'hour') || p.id === service.package_id)
            .map((p) => ({ value: p.id, label: `${p.name} — ${t(`pkg.types.${p.connection_type}`)} — ${money(p.price)}` }))}
        />
      </Form.Item>
      {pkg && (
        <>
          {login && (
            <Row gutter={12}>
              <Col span={12}>
                <Form.Item name="username" label={t('cust.username')} extra={isNew && t('cust.usernameAuto')} rules={isNew ? [] : required}>
                  <Input maxLength={100} placeholder={customer.code} autoComplete="off" />
                </Form.Item>
              </Col>
              <Col span={12}>
                <Form.Item name="password" label={t('login.password')} extra={t(isNew ? 'cust.passwordAuto' : 'cust.keepPassword')}>
                  <Input.Password maxLength={100} placeholder={isNew ? customer.mobile : ''} autoComplete="new-password" />
                </Form.Item>
              </Col>
            </Row>
          )}
          <Row gutter={12}>
            <Col span={12}>
              <Form.Item name="ip_address" label={t('cust.ip')} rules={type === 'static' ? required : []}>
                <Input placeholder="10.10.1.25" />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="mac_address" label={t('cust.mac')}>
                <Input placeholder="AA:BB:CC:DD:EE:FF" />
              </Form.Item>
            </Col>
          </Row>
          {(routers?.length > 0 || service.router_id) && (
            <Form.Item name="router_id" label={t('net.router')} extra={isNew && t('net.routerFieldHelp')}>
              <Select
                allowClear
                placeholder={t(isNew ? 'net.routerDefault' : 'net.sum.no_router')}
                showSearch={{ optionFilterProp: 'label' }}
                options={(routers ?? []).map((r) => ({ value: r.id, label: `${r.name}${r.mode === 'monitor' ? ` (${t('net.mode.monitor')})` : ''}` }))}
              />
            </Form.Item>
          )}
          {billed && (
            <>
              <Row gutter={12}>
                <Col span={12}>
                  <Form.Item name="monthly_fee" label={t('cust.monthlyFee')} extra={t('cust.feeHelp')}>
                    <InputNumber min={0} prefix="৳" placeholder={String(pkg.price)} style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="discount" label={t('cust.monthlyDiscount')}>
                    <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
              </Row>
              <Row gutter={12}>
                <Col span={12}>
                  <Form.Item
                    name="billing_day"
                    label={t('cust.billingDay')}
                    extra={t('cust.billingDayHelp')}
                    dependencies={['first_bill']}
                    rules={firstBill === 'prorated' ? required : []}
                  >
                    <InputNumber min={1} max={28} precision={0} style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="grace_days" label={t('cust.graceDays')} extra={t('cust.graceHelp')}>
                    <InputNumber min={0} max={60} precision={0} style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
              </Row>
            </>
          )}
          {isNew && <DateField name="start_date" label={t('cust.startDate')} allowClear={false} rules={required} />}
          {isNew && billed && (
            <>
              <Form.Item name="first_bill" label={t('cust.firstBill')}>
                <Radio.Group
                  vertical
                  options={['full', 'prorated', 'none'].map((value) => ({ value, label: t(`cust.firstBillOptions.${value}`) }))}
                />
              </Form.Item>
              {firstBill === 'none' && <DateField name="expiry_date" label={t('cust.currentExpiry')} rules={required} />}
              <Form.Item name="otc" label={t('cust.otc')}>
                <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
              </Form.Item>
              {firstBill !== 'none' && <Typography.Text type="secondary">{t('cust.firstDueHelp', { n: options.billing.first_due_days })}</Typography.Text>}
            </>
          )}
        </>
      )}
    </>
  )
}
