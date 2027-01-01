import { useState } from 'react'
import { App, Button, Card, Form, InputNumber, Radio, Result, Skeleton, Switch } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'

const ENDPOINT = '/studio/billing/settings'
const KEY = ['studio', 'billing-settings']

// সেটিংস → বিলিং: স্বয়ংক্রিয় বিল ও বন্ধের নিয়ম
export default function Billing() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const { data, error } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get(ENDPOINT)).data.data })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  async function save(values) {
    setSaving(true)
    try {
      const res = await api.put(ENDPOINT, values)
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['studio'] })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  const number = (name, max, suffix) => (
    <Form.Item name={name} label={t(`billSet.${name}`)} extra={t(`billSet.${name}_help`)} rules={[{ required: true, message: t('login.required') }]}>
      <InputNumber min={0} max={max} suffix={suffix} style={{ width: 160 }} />
    </Form.Item>
  )
  const toggle = (name) => (
    <Form.Item name={name} label={t(`billSet.${name}`)} extra={t(`billSet.${name}_help`)} valuePropName="checked">
      <Switch />
    </Form.Item>
  )

  return (
    <>
      <PageHeader title={t('menu.billingSettings')} />
      <Card style={{ maxWidth: 720 }}>
        <Form form={form} layout="vertical" initialValues={data} onFinish={save} disabled={!can('billing.manage')}>
          {toggle('auto_invoice')}
          {number('invoice_days_before', 28, t('billSet.days'))}
          {toggle('auto_suspend')}
          {number('default_grace_days', 60, t('billSet.days'))}
          {number('first_due_days', 60, t('billSet.days'))}
          <Form.Item name="renew_from" label={t('billSet.renew_from')}>
            <Radio.Group vertical options={['payment', 'expiry'].map((value) => ({ value, label: t(`billSet.renew.${value}`) }))} />
          </Form.Item>
          {number('vat_percent', 50, '%')}
          <Form.Item name="vat_mode" label={t('billSet.vat_mode')} extra={t('billSet.vat_mode_help')}>
            <Radio.Group vertical options={['exclusive', 'inclusive'].map((value) => ({ value, label: t(`billSet.vatMode.${value}`) }))} />
          </Form.Item>
          {number('waiver_approval_above', 9999999, '৳')}
          {number('temp_extend_max_days', 15, t('billSet.days'))}
          {can('billing.manage') && (
            <Button type="primary" htmlType="submit" loading={saving}>
              {t('common.save')}
            </Button>
          )}
        </Form>
      </Card>
    </>
  )
}
