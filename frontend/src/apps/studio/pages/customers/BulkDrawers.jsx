import { useState } from 'react'
import { Alert, App, Button, Drawer, Form, Input, InputNumber, Select, Space, Typography } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'

// কাস্টমার তালিকা → একসাথে কাজ। আগে "কয়টা পড়বে দেখুন" (preview), তারপর নিশ্চিত করে প্রয়োগ।
// তালিকার ফিল্টার (ব্রাঞ্চ/জোন/এলাকা/প্যাকেজ) এখানে আগে থেকে বসানো থাকে।

const toId = (value) => (value ? Number(value) : undefined)

export function BulkExtendDrawer({ filters, onClose }) {
  const { t } = useTranslation()
  return (
    <BulkDrawer
      title={t('cust.bulkExtend')}
      help={t('cust.bulkExtendHelp')}
      url="/studio/services/bulk/extend"
      initialValues={{ filter: scopeFrom(filters, true), days: 1 }}
      onClose={onClose}
    >
      <ScopeFields withPackage />
      <Form.Item name="days" label={t('bill.days')} rules={[{ required: true, message: t('login.required') }]}>
        <InputNumber min={1} max={15} precision={0} style={{ width: 160 }} />
      </Form.Item>
      <Reason />
    </BulkDrawer>
  )
}

export function BulkPackageDrawer({ filters, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useCustomerOptions()
  return (
    <BulkDrawer
      title={t('cust.bulkPackage')}
      help={t('cust.bulkPackageHelp')}
      url="/studio/services/bulk/package"
      initialValues={{ filter: scopeFrom(filters, true) }}
      onClose={onClose}
    >
      <Form.Item name={['filter', 'package_id']} label={t('cust.fromPackage')} rules={[{ required: true, message: t('login.required') }]}>
        <Select showSearch={{ optionFilterProp: 'label' }} options={options?.packages.map((p) => ({ value: p.id, label: p.name }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={[['filter', 'package_id']]}>
        {({ getFieldValue }) => {
          const from = options?.packages.find((p) => p.id === getFieldValue(['filter', 'package_id']))
          const targets = options?.packages.filter((p) => p.status === 'active' && p.id !== from?.id && (!from || p.connection_type === from.connection_type))
          return (
            <Form.Item name="to_package_id" label={t('cust.toPackage')} rules={[{ required: true, message: t('login.required') }]}>
              <Select showSearch={{ optionFilterProp: 'label' }} options={targets?.map((p) => ({ value: p.id, label: p.name }))} />
            </Form.Item>
          )
        }}
      </Form.Item>
      <ScopeFields />
      <Reason />
    </BulkDrawer>
  )
}

function scopeFrom(filters, withPackage) {
  return {
    branch_id: toId(filters.branch_id),
    zone_id: toId(filters.zone_id),
    area_id: toId(filters.area_id),
    ...(withPackage ? { package_id: toId(filters.package_id) } : {}),
  }
}

function Reason() {
  const { t } = useTranslation()
  return (
    <Form.Item name="reason" label={t('bill.reason')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
      <Input.TextArea rows={2} maxLength={200} />
    </Form.Item>
  )
}

// কাদের উপর: ব্রাঞ্চ → জোন → এলাকা (+ প্যাকেজ); ফাঁকা = সব
function ScopeFields({ withPackage }) {
  const { t } = useTranslation()
  const { data: options } = useCustomerOptions()
  const form = Form.useFormInstance()
  const branch = Form.useWatch(['filter', 'branch_id'], form)
  const zone = Form.useWatch(['filter', 'zone_id'], form)
  if (!options) return null
  const named = (list) => list.map((x) => ({ value: x.id, label: x.name }))
  const select = (name, label, list, reset = []) => (
    <Form.Item name={['filter', name]} label={label}>
      <Select
        allowClear
        showSearch={{ optionFilterProp: 'label' }}
        options={named(list)}
        onChange={() => reset.forEach((field) => form.setFieldValue(['filter', field], undefined))}
      />
    </Form.Item>
  )
  return (
    <>
      <Typography.Text strong>{t('cust.bulkScope')}</Typography.Text>
      <div style={{ marginTop: 8 }}>
        {options.all_branches && options.branches.length > 1 && select('branch_id', t('locations.branch'), options.branches, ['zone_id', 'area_id'])}
        {select('zone_id', t('locations.zone'), options.zones.filter((z) => !branch || z.branch_id === branch), ['area_id'])}
        {zone && select('area_id', t('locations.area'), options.areas.filter((a) => a.zone_id === zone))}
        {withPackage && select('package_id', t('cust.package'), options.packages)}
      </div>
    </>
  )
}

function BulkDrawer({ title, help, url, initialValues, onClose, children }) {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [count, setCount] = useState(null)
  const [busy, setBusy] = useState(false)

  const body = (values) => ({ ...values, filter: Object.fromEntries(Object.entries(values.filter || {}).filter(([, v]) => v)) })

  async function check() {
    clearFormErrors(form)
    const values = await form.validateFields()
    setBusy(true)
    try {
      const res = await api.post(url, { ...body(values), preview: true })
      setCount(res.data.data.count)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  function apply() {
    modal.confirm({
      title: t('cust.bulkConfirm', { n: count }),
      okText: t('common.yes'),
      cancelText: t('common.cancel'),
      onOk: async () => {
        try {
          const res = await api.post(url, body(form.getFieldsValue(true)))
          message.success(res.data.message)
          queryClient.invalidateQueries()
          onClose()
        } catch (e) {
          message.error(apiErrorMessage(e))
        }
      },
    })
  }

  return (
    <Drawer
      open
      title={title}
      onClose={onClose}
      size={460}
      mask={{ closable: false }}
      footer={
        <Space style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <Button onClick={onClose}>{t('common.cancel')}</Button>
          <Button loading={busy} onClick={check}>
            {t('cust.bulkCheck')}
          </Button>
          <Button type="primary" disabled={!count} onClick={apply}>
            {t('cust.bulkApply')}
          </Button>
        </Space>
      }
    >
      <Typography.Paragraph type="secondary">{help}</Typography.Paragraph>
      <Form form={form} layout="vertical" initialValues={initialValues} onValuesChange={() => setCount(null)} autoComplete="off">
        {children}
      </Form>
      {count !== null && <Alert type={count ? 'info' : 'warning'} showIcon title={t('cust.bulkCount', { n: count })} />}
    </Drawer>
  )
}
