import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { App, Button, Card, Form, Input, Result, Skeleton, Space, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, csrf, formErrors } from '@/api/client'
import PayForm from '@/components/payment/PayForm'
import { usePayOptions } from '@/components/payment/payApi'
import PayResult from '@/components/payment/PayResult'
import { money } from '@/utils/money'
import { Page, Steps } from './parts'

function Frame({ title, help, children, footer = true }) {
  const { t } = useTranslation()
  return (
    <div style={{ maxWidth: 480, margin: '32px auto', padding: '0 16px' }}>
      <Card>
        {title && (
          <Typography.Title level={3} style={{ marginTop: 0, textAlign: 'center' }}>
            {title}
          </Typography.Title>
        )}
        {help && (
          <Typography.Paragraph type="secondary" style={{ textAlign: 'center' }}>
            {help}
          </Typography.Paragraph>
        )}
        {children}
      </Card>
      {footer && (
        <Typography.Paragraph type="secondary" style={{ textAlign: 'center', marginTop: 16 }}>
          {t('pay.haveAccount')} <Link to="/login">{t('website.customerLogin')}</Link>
        </Typography.Paragraph>
      )}
    </div>
  )
}

// /pay — Quick Pay: লগিন ছাড়া কাস্টমার আইডি দিয়ে বিল (নাম ঢাকা দেখায়, যাতে ভুল আইডিতে না যায়)
export default function QuickPay() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [params] = useSearchParams()
  const [form] = Form.useForm()
  const [customer, setCustomer] = useState(null)
  const [busy, setBusy] = useState(false)
  const options = usePayOptions()

  async function lookup({ code }) {
    clearFormErrors(form)
    setBusy(true)
    try {
      setCustomer((await api.get('/public/quick-pay', { params: { code: code.trim() }, skipAuthEvent: true })).data.data)
    } catch (e) {
      const fields = formErrors(e)
      if (fields.length) form.setFields(fields)
      else message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  let body
  if (options.error) body = <Result status="warning" title={apiErrorMessage(options.error)} />
  else if (!options.data) body = <Skeleton active />
  else if (!options.data.gateways.length) body = <Result status="info" title={t('pay.unavailable')} subTitle={t('pay.unavailableHelp')} />
  else if (!customer) {
    body = (
      <Form form={form} layout="vertical" requiredMark={false} onFinish={lookup} initialValues={{ code: params.get('code') || '' }}>
        <Form.Item
          name="code"
          label={t('portal.customerId')}
          extra={t('pay.codeHelp')}
          rules={[{ required: true, whitespace: true, message: t('pay.codeRequired') }]}
        >
          <Input size="large" maxLength={30} inputMode="numeric" autoComplete="off" autoFocus />
        </Form.Item>
        <Button type="primary" htmlType="submit" size="large" block loading={busy} style={{ height: 52 }}>
          {t('pay.next')}
        </Button>
      </Form>
    )
  } else {
    body = (
      <>
        <div style={{ background: 'rgba(21,101,192,.06)', borderRadius: 10, padding: '12px 14px', marginBottom: 16, lineHeight: 1.9 }}>
          <div>
            {t('portal.customerId')}: <b>{customer.code}</b>
          </div>
          <div>
            {t('common.name')}: <b>{customer.name}</b>
          </div>
          <div>
            {t('portal.due')}: <b style={{ color: customer.due > 0 ? '#C62828' : undefined }}>{money(customer.due)}</b>
          </div>
          <Button type="link" size="small" style={{ padding: 0 }} onClick={() => setCustomer(null)}>
            {t('pay.notYou')}
          </Button>
        </div>
        <PayForm
          options={options.data}
          defaultAmount={customer.due}
          start={async (values) => {
            await csrf() // একই সাইট থেকে POST — CSRF কুকি লাগে
            return api.post('/public/quick-pay', { ...values, code: customer.code }, { skipAuthEvent: true })
          }}
        />
      </>
    )
  }

  return (
    <Page name="pay" bare>
      <div style={{ padding: '40px 0' }}>
        <Frame help={!customer ? t('pay.quickHelp') : undefined}>{body}</Frame>
      </div>
      <Steps name="pay_steps" soft />
    </Page>
  )
}

// /pay/result?ref= — Quick Pay এর ফলাফল
export function QuickPayResult() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  return (
    <Frame footer={false}>
      <PayResult
        refId={params.get('ref')}
        retryTo="/pay"
        actions={(main) => (
          <Space wrap style={{ justifyContent: 'center' }}>
            <Link to="/">
              <Button>{t('website.goHome')}</Button>
            </Link>
            <Link to="/login">
              <Button type={main ? 'primary' : 'default'}>{t('website.customerLogin')}</Button>
            </Link>
          </Space>
        )}
      />
    </Frame>
  )
}
