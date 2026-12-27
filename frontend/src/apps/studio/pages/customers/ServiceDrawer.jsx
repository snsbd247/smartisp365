import { Col, Form, Input, InputNumber, Radio, Row, Select, Typography } from 'antd'
import dayjs from 'dayjs'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateField from '@/components/DateField'
import FormDrawer from '@/components/FormDrawer'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useRouters } from '@/hooks/useRouters'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'

// কানেকশন যোগ ও এডিট (প্যাকেজ, ইউজারনেম, পাসওয়ার্ড …); service = {} হলে নতুন
export default function ServiceDrawer({ customer, service, onClose }) {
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
