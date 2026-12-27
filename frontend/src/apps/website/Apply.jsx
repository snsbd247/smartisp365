import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { App, Button, Form, Input, Result, Skeleton } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, csrf, formErrors } from '@/api/client'
import ApplyFields from '@/components/field/ApplyFields'
import { useCompany } from '@/hooks/useCompany'
import { withNulls } from '@/utils/form'
import { Page } from './parts'
import { useConnectionOptions } from './useConnectionOptions'
import { term } from '@/utils/bangla'

// /apply — নতুন কানেকশনের আবেদন (?package=ID দিলে প্যাকেজ আগে থেকে বাছা)
export default function Apply() {
  const { t } = useTranslation()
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
            <Form.Item name="website" label={term('Website')}>
              <Input tabIndex={-1} autoComplete="off" />
            </Form.Item>
          </div>
          <Button type="primary" htmlType="submit" block loading={saving}>
            {t('field.submitRequest')}
          </Button>
        </Form>
    )
  }

  return (
    <Page name="apply">
      <div className="w-form w-form-narrow">{body}</div>
    </Page>
  )
}
