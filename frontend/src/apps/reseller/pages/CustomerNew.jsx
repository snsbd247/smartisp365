import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { App, Button, Card, Col, Divider, Form, Input, Result, Row, Select, Skeleton, Typography } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import CustomerFields from '@/apps/studio/pages/customers/CustomerFields'
import PageHeader from '@/components/PageHeader'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import { useOptions } from './useOptions'

// রিসেলার → নতুন কাস্টমার + কানেকশন; তারপর রিচার্জের জন্য প্রোফাইলে যায়
export default function CustomerNew() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const { data: options, error } = useOptions()
  const packageId = Form.useWatch('package_id', form)

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!options) return <Skeleton active />

  const type = options.packages.find((p) => p.id === packageId)?.connection_type
  const login = !type || type === 'pppoe' || type === 'hotspot'
  const required = [{ required: true, message: t('login.required') }]

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post('/reseller/customers', withNulls(values))
      message.success(res.data.message, 6)
      queryClient.invalidateQueries()
      navigate(`/reseller/customers/${res.data.data.id}`, { replace: true })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
      setSaving(false)
    }
  }

  return (
    <>
      <PageHeader title={t('menu.customerNew')} />
      <Card>
        <Form form={form} layout="vertical" autoComplete="off" scrollToFirstError initialValues={{ branch_id: options.branches[0]?.id }} onFinish={save}>
          <CustomerFields options={options} span={8} office={false} />
          <Divider titlePlacement="start">{t('cust.connections')}</Divider>
          <Row gutter={16}>
            <Col xs={24} md={8}>
              <Form.Item name="package_id" label={t('cust.package')} rules={required}>
                <Select showSearch={{ optionFilterProp: 'label' }} options={options.packages.map((p) => ({ value: p.id, label: `${p.name} — ${money(p.price)}${p.rate !== null && p.rate !== undefined ? ` (${t('reseller.yourCost', { amount: money(p.rate) })})` : ''}` }))} />
              </Form.Item>
            </Col>
            {login && (
              <>
                <Col xs={24} md={8}>
                  <Form.Item name="username" label={t('cust.username')} extra={t('cust.usernameAuto')}>
                    <Input maxLength={100} placeholder={t('portal.customerId')} autoComplete="off" />
                  </Form.Item>
                </Col>
                <Col xs={24} md={8}>
                  <Form.Item name="password" label={t('login.password')} extra={t('cust.passwordAuto')}>
                    <Input.Password maxLength={100} autoComplete="new-password" />
                  </Form.Item>
                </Col>
              </>
            )}
            {type === 'static' && (
              <Col xs={24} md={8}>
                <Form.Item name="ip_address" label={t('cust.ip')} rules={required}>
                  <Input />
                </Form.Item>
              </Col>
            )}
            <Col xs={24} md={8}>
              <Form.Item name="mac_address" label={t('cust.mac')}>
                <Input placeholder="AA:BB:CC:DD:EE:FF" />
              </Form.Item>
            </Col>
          </Row>
          <Typography.Paragraph type="secondary">{t('reseller.newHelp')}</Typography.Paragraph>
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('common.save')}
          </Button>
        </Form>
      </Card>
    </>
  )
}
