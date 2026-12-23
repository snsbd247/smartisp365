import { useState } from 'react'
import { Alert, App, Button, Form, InputNumber, Result, Tag, Typography } from 'antd'
import { CreditCardOutlined, ExperimentOutlined, MobileOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { money } from '@/utils/money'
import { appBase } from './payApi'

// গেটওয়ের রঙ ও আইকন
const LOOK = {
  bkash: { color: '#E2136E', icon: <MobileOutlined /> },
  nagad: { color: '#F7941D', icon: <MobileOutlined /> },
  sslcommerz: { color: '#1565C0', icon: <CreditCardOutlined /> },
  test: { color: '#607D8B', icon: <ExperimentOutlined /> },
}

export function GatewayName({ gateway, label, sandbox }) {
  const { t } = useTranslation()
  const look = LOOK[gateway] ?? LOOK.test
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, flexWrap: 'wrap' }}>
      <span style={{ color: look.color }}>{look.icon}</span>
      {t(`pay.gateways.${gateway}`, label ?? gateway)}
      {sandbox && <Tag color="warning">{t('pay.sandbox')}</Tag>}
    </span>
  )
}

// বড় বোতামের মতো মাধ্যম বাছাই (Form.Item এর ভেতরে value/onChange)
export function GatewayPicker({ gateways, value, onChange }) {
  const { t } = useTranslation()
  return (
    <div role="radiogroup" style={{ display: 'grid', gap: 8 }}>
      {gateways.map((g) => {
        const look = LOOK[g.name] ?? LOOK.test
        const active = value === g.name
        return (
          <button
            key={g.name}
            type="button"
            role="radio"
            aria-checked={active}
            onClick={() => onChange?.(g.name)}
            style={{
              display: 'flex',
              alignItems: 'center',
              gap: 12,
              padding: '12px 14px',
              minHeight: 52,
              borderRadius: 10,
              border: `2px solid ${active ? look.color : 'rgba(128,128,128,.3)'}`,
              background: active ? `${look.color}14` : 'transparent',
              color: 'inherit',
              cursor: 'pointer',
              textAlign: 'left',
              fontSize: 16,
            }}
          >
            <span style={{ fontSize: 22, color: look.color, display: 'flex' }}>{look.icon}</span>
            <span style={{ flex: 1 }}>{t(`pay.gateways.${g.name}`, g.label)}</span>
            {g.sandbox && <Tag color="warning">{t('pay.sandbox')}</Tag>}
          </button>
        )
      })}
    </div>
  )
}

// টাকার পরিমাণ + মাধ্যম → গেটওয়ের পেজে (পোর্টাল ও ওয়েবসাইটের Quick Pay)।
// start(values) → axios response, data.data = { url, ref }
export default function PayForm({ options, defaultAmount, start, children }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [busy, setBusy] = useState(false)
  const gateway = Form.useWatch('gateway', form)
  const { gateways } = options

  if (!gateways.length) return <Result status="info" title={t('pay.unavailable')} subTitle={t('pay.unavailableHelp')} />

  async function submit(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      const res = await start({ ...values, base: appBase() })
      window.location.assign(res.data.data.url) // গেটওয়ের পেজে; ফেরার পর ফলাফলের পেজ
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
      setBusy(false)
    }
  }

  const amount = defaultAmount > 0 ? Math.min(Math.max(Math.round(defaultAmount * 100) / 100, options.min), options.max) : undefined

  return (
    <Form
      form={form}
      layout="vertical"
      requiredMark={false}
      onFinish={submit}
      initialValues={{ amount, gateway: gateways.length === 1 ? gateways[0].name : undefined }}
    >
      {children}
      <Form.Item
        name="amount"
        label={t('pay.amount')}
        rules={[{ required: true, message: t('pay.amountRequired') }]}
        extra={t('pay.limits', { min: money(options.min), max: money(options.max) })}
      >
        <InputNumber min={options.min} max={options.max} precision={2} prefix="৳" size="large" inputMode="decimal" style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="gateway" label={t('pay.method')} rules={[{ required: true, message: t('pay.methodRequired') }]}>
        <GatewayPicker gateways={gateways} />
      </Form.Item>
      {gateways.find((g) => g.name === gateway)?.sandbox && (
        <Alert type="warning" showIcon title={t('pay.sandboxHelp')} style={{ marginBottom: 16 }} />
      )}
      <Button type="primary" htmlType="submit" size="large" block loading={busy} style={{ height: 52 }}>
        {t('pay.continue')}
      </Button>
      <Typography.Paragraph type="secondary" style={{ margin: '12px 0 0', fontSize: 13, textAlign: 'center' }}>
        {t('pay.redirectHelp')}
      </Typography.Paragraph>
    </Form>
  )
}
