import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Alert, App, Button, Card, Input, InputNumber, Result, Skeleton, Space, Typography } from 'antd'
import { CheckCircleFilled, LoadingOutlined, PhoneOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, csrf } from '@/api/client'
import { appBase, gatewayColor, usePayOptions } from '@/components/payment/payApi'
import PayResult from '@/components/payment/PayResult'
import { useCompany } from '@/hooks/useCompany'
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

const LOOKUP_DELAY = 600 // লেখা থামার এতক্ষণ পর নিজে থেকে খোঁজা (মিলিসেকেন্ড)

// /pay — কাস্টমার আইডি লিখলেই নাম (ঢাকা) ও বকেয়া আসে, এক চাপে গেটওয়ের পেজে।
// একটা গেটওয়ে চালু থাকলে একটাই বোতাম, একাধিক থাকলে প্রতিটার আলাদা বোতাম।
export default function QuickPay() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const company = useCompany()
  const [params] = useSearchParams()
  const [code, setCode] = useState(params.get('code') || '')
  const [found, setFound] = useState(null) // { typed, customer } বা { typed, error }
  const [looking, setLooking] = useState(false)
  const [custom, setCustom] = useState(null) // নিজে লেখা টাকা; null = পুরো বকেয়া
  const [paying, setPaying] = useState(null)
  const lastTyped = useRef('')
  const options = usePayOptions()

  const typed = code.trim()
  const current = found?.typed === typed ? found : null
  const customer = current?.customer

  const lookup = useCallback(async (value) => {
    lastTyped.current = value
    setLooking(true)
    let result
    try {
      result = { typed: value, customer: (await api.get('/public/quick-pay', { params: { code: value }, skipAuthEvent: true })).data.data }
    } catch (e) {
      result = { typed: value, error: apiErrorMessage(e) }
    }
    if (lastTyped.current === value) {
      setFound(result)
      setLooking(false)
    }
    return result
  }, [])

  useEffect(() => {
    if (!typed || lastTyped.current === typed) return undefined
    const timer = setTimeout(() => lookup(typed), LOOKUP_DELAY)
    return () => clearTimeout(timer)
  }, [typed, lookup])

  if (options.error || !options.data) {
    return (
      <Shell>{options.error ? <Result status="warning" title={apiErrorMessage(options.error)} /> : <Skeleton active />}</Shell>
    )
  }

  const { gateways, min, max } = options.data
  const dueOf = (c) => Math.round((c?.due ?? 0) * 100) / 100
  const payable = (c) => dueOf(c) >= min && dueOf(c) <= max // পুরো বকেয়া এক চাপে দেওয়া যায়
  const askAmount = customer && gateways.length > 0 && (custom !== null || !payable(customer))
  const amount = custom ?? (payable(customer) ? dueOf(customer) : null)

  async function pay(gateway) {
    if (!typed) {
      setFound({ typed, error: t('pay.codeRequired') })
      return
    }
    setPaying(gateway?.name ?? 'any')
    try {
      const c = customer ?? (await lookup(typed)).customer
      const value = customer ? amount : payable(c) ? dueOf(c) : null
      if (!c || !gateway) return // আইডি ভুল, বা আগে গেটওয়ে বাছতে হবে
      if (!value) {
        if (customer) message.warning(t('pay.amountRequired'))
        return
      }
      await csrf() // একই সাইট থেকে POST — CSRF কুকি লাগে
      const res = await api.post('/public/quick-pay', { code: c.code, amount: value, gateway: gateway.name, base: appBase() }, { skipAuthEvent: true })
      window.location.assign(res.data.data.url)
      return
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setPaying(null)
    }
  }

  const only = gateways.length === 1 ? gateways[0] : null
  const buttonStyle = { height: 54, fontSize: 17, fontWeight: 600 }

  return (
    <Shell help={t('pay.quickHelp')}>
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (gateways.length && (only || !customer)) pay(only)
          else if (!customer && typed) lookup(typed)
        }}
      >
        <label htmlFor="pay-code" style={{ display: 'block', marginBottom: 6, fontWeight: 600 }}>
          {t('portal.customerId')}
        </label>
        <Input
          id="pay-code"
          size="large"
          value={code}
          onChange={(e) => {
            setCode(e.target.value)
            setCustom(null)
          }}
          maxLength={30}
          inputMode="numeric"
          autoComplete="off"
          autoFocus
          status={current?.error ? 'error' : undefined}
          suffix={looking ? <LoadingOutlined /> : customer ? <CheckCircleFilled style={{ color: '#2E7D32' }} /> : <span />}
          style={{ height: 54, fontSize: 20 }}
        />
        <div role="status" style={{ minHeight: 22, marginTop: 4, fontSize: 13, color: current?.error ? '#C62828' : undefined, opacity: current?.error ? 1 : 0.65 }}>
          {current?.error || (!customer && t('pay.codeHelp'))}
        </div>

        {customer && (
          <div style={{ background: 'rgba(21,101,192,.06)', borderRadius: 12, padding: '14px 16px', margin: '4px 0 16px', textAlign: 'center' }}>
            <div>{customer.name}</div>
            <div style={{ fontSize: 13, opacity: 0.7, marginTop: 6 }}>{t('portal.due')}</div>
            <div style={{ fontSize: 30, fontWeight: 700, lineHeight: 1.3, color: customer.due > 0 ? '#C62828' : '#2E7D32' }}>{money(customer.due)}</div>
            {customer.due <= 0 && <div style={{ fontSize: 13 }}>{t(gateways.length ? 'pay.advanceHelp' : 'pay.nothingDue')}</div>}
          </div>
        )}

        {gateways.length === 0 ? (
          <Alert
            type="info"
            showIcon
            title={t('pay.unavailable')}
            description={
              <>
                {t('pay.unavailableHelp')}
                {(company.hotline || company.phone) && (
                  <div style={{ marginTop: 8 }}>
                    <a href={`tel:${company.hotline || company.phone}`}>
                      <PhoneOutlined /> {company.hotline || company.phone}
                    </a>
                  </div>
                )}
              </>
            }
          />
        ) : (
          <>
            {askAmount && (
              <div style={{ marginBottom: 16 }}>
                <label htmlFor="pay-amount" style={{ display: 'block', marginBottom: 6, fontWeight: 600 }}>
                  {t('pay.amount')}
                </label>
                <InputNumber
                  id="pay-amount"
                  value={custom}
                  onChange={(v) => setCustom(v ?? 0)}
                  min={0}
                  max={max}
                  precision={2}
                  prefix="৳"
                  size="large"
                  inputMode="decimal"
                  style={{ width: '100%' }}
                />
                <div style={{ fontSize: 13, opacity: 0.65, marginTop: 4 }}>{t('pay.limits', { min: money(min), max: money(max) })}</div>
              </div>
            )}
            <div style={{ display: 'grid', gap: 10 }}>
              {only || !customer ? (
                <Button type="primary" htmlType="submit" block loading={paying !== null} style={buttonStyle}>
                  {customer && amount ? t('pay.payNow', { amount: money(amount) }) : t('pay.payBill')}
                </Button>
              ) : (
                gateways.map((g) => (
                  <Button
                    key={g.name}
                    type="primary"
                    block
                    loading={paying === g.name}
                    disabled={paying !== null && paying !== g.name}
                    onClick={() => pay(g)}
                    style={{ ...buttonStyle, background: gatewayColor(g.name) }}
                  >
                    {t(amount ? 'pay.payWith' : 'pay.payWithAny', { gateway: t(`pay.gateways.${g.name}`, g.label), amount: money(amount) })}
                  </Button>
                ))
              )}
            </div>
            {customer && !askAmount && (
              <div style={{ textAlign: 'center', marginTop: 8 }}>
                <Button type="link" onClick={() => setCustom(dueOf(customer))}>
                  {t('pay.otherAmount')}
                </Button>
              </div>
            )}
            {gateways.some((g) => g.sandbox) && <Alert type="warning" showIcon title={t('pay.sandboxHelp')} style={{ marginTop: 12 }} />}
            <Typography.Paragraph type="secondary" style={{ margin: '12px 0 0', fontSize: 13, textAlign: 'center' }}>
              {t('pay.redirectHelp')}
            </Typography.Paragraph>
          </>
        )}
      </form>
    </Shell>
  )
}

function Shell({ help, children }) {
  return (
    <Page name="pay" bare>
      <div style={{ padding: '40px 0' }}>
        <Frame help={help}>{children}</Frame>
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
