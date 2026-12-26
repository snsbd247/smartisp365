import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { App, Button, Card, Form, Input, Result, Skeleton, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, csrf, formErrors } from '@/api/client'
import ApplyFields from '@/components/field/ApplyFields'
import { useCompany } from '@/hooks/useCompany'
import { usePageTitle } from '@/hooks/usePageTitle'
import { withNulls } from '@/utils/form'
import { useConnectionOptions } from './useConnectionOptions'

// /apply — নতুন কানেকশনের আবেদন (?package=ID দিলে প্যাকেজ আগে থেকে বাছা)
export default function Apply() {
  const { t } = useTranslation()
  usePageTitle(t('website.applyTitle'))
  const { message } = App.useApp()
  const company = useCompany()
  const [params] = useSearchParams()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const [done, setDone] = useState(null)
  const { data: options, error } = useConnectionOptions()
  const hotline = company.hotline || company.phone
  const packageId = Number(params.get('package'))

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      await csrf()
      const res = await api.post('/public/connection-requests', withNulls(values), { skipAuthEvent: true })
      setDone({ ...res.data.data, message: res.data.message })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  let body
  if (error) body = <Result status="warning" title={apiErrorMessage(error)} />
  else if (!options) body = <Skeleton active />
  else if (done) {
    body = (
      <Result
        status={done.duplicate ? 'info' : 'success'}
        title={done.message}
        subTitle={done.number && t('website.applyNumber', { number: done.number })}
        extra={
          <Link to="/">
            <Button type="primary">{t('website.goHome')}</Button>
          </Link>
        }
      />
    )
  } else if (!options.form) {
    body = <Result status="info" title={t('website.applyClosed')} subTitle={hotline && `${t('website.contact.hotline')}: ${hotline}`} />
  } else {
    body = (
      <>
        <Typography.Title level={3} style={{ marginTop: 0, textAlign: 'center' }}>
          {t('website.applyTitle')}
        </Typography.Title>
        <Typography.Paragraph type="secondary" style={{ textAlign: 'center' }}>
          {t('website.applyHelp')}
        </Typography.Paragraph>
        <Form
          form={form}
          layout="vertical"
          size="large"
          onFinish={finish}
          initialValues={{ package_id: options.packages.some((p) => p.id === packageId) ? packageId : undefined }}
        >
          <ApplyFields options={options} gps={window.isSecureContext} />
          {/* মানুষ এই ঘর দেখে না; বট পূরণ করলে আবেদন জমা হয় না */}
          <div aria-hidden="true" style={{ position: 'absolute', left: -9999 }}>
            <Form.Item name="website" label="Website">
              <Input tabIndex={-1} autoComplete="off" />
            </Form.Item>
          </div>
          <Button type="primary" htmlType="submit" block loading={saving}>
            {t('field.submitRequest')}
          </Button>
        </Form>
      </>
    )
  }

  return (
    <div style={{ maxWidth: 560, margin: '32px auto', padding: '0 16px' }}>
      <Card>{body}</Card>
    </div>
  )
}
