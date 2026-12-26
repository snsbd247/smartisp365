import { useState } from 'react'
import { Alert, App, Button, Card, Col, Form, Input, Row } from 'antd'
import { SearchOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import LookupReport from './LookupReport'
import { useUnlock } from './useUnlock'

// খোঁজার ফর্মের কাঠামো: রেফারেন্স ও কারণ সবসময় লাগে, প্রতিটা খোঁজা লেখা থাকে
export default function SearchPage({ title, url, initialValues, toBody, children }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const { guard, unlockModal } = useUnlock()
  const [busy, setBusy] = useState(false)
  const [lookup, setLookup] = useState(null)
  const required = [{ required: true, whitespace: true, message: t('login.required') }]

  async function search(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      const res = await guard(() => api.post(url, toBody(values)))
      if (res) setLookup(res.data.data)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <PageHeader title={title} />
      <Card style={{ marginBottom: 16 }}>
        <Form form={form} layout="vertical" initialValues={initialValues} onFinish={search} autoComplete="off" onValuesChange={() => setLookup(null)}>
          <Row gutter={16}>
            {children}
            <Col xs={24} md={8}>
              <Form.Item name="reference_no" label={t('btrc.reference')} rules={required} tooltip={t('btrc.referenceHelp')}>
                <Input maxLength={100} />
              </Form.Item>
            </Col>
            <Col xs={24} md={16}>
              <Form.Item name="reason" label={t('btrc.reason')} rules={required}>
                <Input maxLength={500} />
              </Form.Item>
            </Col>
          </Row>
          <Alert type="info" showIcon title={t('btrc.recorded')} style={{ marginBottom: 16 }} />
          <Button type="primary" htmlType="submit" icon={<SearchOutlined />} loading={busy}>
            {t('btrc.search')}
          </Button>
        </Form>
      </Card>
      {lookup && <LookupReport lookup={lookup} />}
      {unlockModal}
    </>
  )
}
