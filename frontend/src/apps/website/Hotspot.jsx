import { useState } from 'react'
import { Link, useLocation, useSearchParams } from 'react-router-dom'
import { App, Button, Card, Form, Input, Result, Skeleton, Typography } from 'antd'
import { WifiOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, csrf, formErrors } from '@/api/client'
import { appBase } from '@/components/payment/payApi'
import { GatewayPicker } from '@/components/payment/PayForm'
import { money, speed } from '@/utils/money'
import { term } from '@/utils/bangla'

// /hotspot — WiFi কোড কেনা (Hotspot লগিন পেজ থেকেও আসে, ?router= সহ)
export default function Hotspot() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [params] = useSearchParams()
  const { state } = useLocation() // পোর্টালের "আবার কিনুন" থেকে নাম ও মোবাইল
  const router = params.get('router') || undefined
  const [form] = Form.useForm()
  const [busy, setBusy] = useState(false)
  const packageId = Form.useWatch('package_id', form)
  const { data, error } = useQuery({ queryKey: ['public', 'hotspot', router], queryFn: async () => (await api.get('/public/hotspot', { params: { router }, skipAuthEvent: true })).data.data })

  async function submit(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      await csrf()
      const res = await api.post('/public/hotspot/buy', { ...values, router, login: params.get('login') || undefined, base: appBase() }, { skipAuthEvent: true })
      window.location.assign(res.data.data.url)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
      setBusy(false)
    }
  }

  let body
  if (error) body = <Result status="warning" title={apiErrorMessage(error)} />
  else if (!data) body = <Skeleton active />
  else if (!data.enabled || !data.packages.length) body = <Result status="info" title={t('hotspot.closed')} subTitle={t('hotspot.closedHelp')} />
  else {
    body = (
      <Form form={form} layout="vertical" requiredMark={false} onFinish={submit} initialValues={{ name: state?.name, mobile: state?.mobile, gateway: data.gateways.length === 1 ? data.gateways[0].name : undefined }}>
        <Form.Item name="package_id" label={t('hotspot.pick')} rules={[{ required: true, message: t('hotspot.pickRequired') }]}>
          <PackagePicker packages={data.packages} />
        </Form.Item>
        <Form.Item name="name" label={t('hotspot.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
          <Input size="large" maxLength={150} autoComplete="name" />
        </Form.Item>
        <Form.Item name="mobile" label={t('net.mobile')} extra={t('hotspot.mobileHelp')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
          <Input size="large" inputMode="tel" maxLength={16} placeholder={term('01XXXXXXXXX')} />
        </Form.Item>
        <Form.Item name="gateway" label={t('pay.method')} rules={[{ required: true, message: t('pay.methodRequired') }]}>
          <GatewayPicker gateways={data.gateways} />
        </Form.Item>
        <Button type="primary" htmlType="submit" size="large" block loading={busy} style={{ height: 52 }}>
          {packageId ? t('hotspot.buyFor', { amount: money(data.packages.find((p) => p.id === packageId)?.price) }) : t('hotspot.buy')}
        </Button>
      </Form>
    )
  }
  return (
    <div style={{ maxWidth: 480, margin: '32px auto', padding: '0 16px' }}>
      <Card>
        <Typography.Title level={3} style={{ marginTop: 0, textAlign: 'center' }}>
          <WifiOutlined /> {t('hotspot.title')}
        </Typography.Title>
        {body}
      </Card>
    </div>
  )
}

function PackagePicker({ packages, value, onChange }) {
  const { t } = useTranslation()
  return (
    <div role="radiogroup" style={{ display: 'grid', gap: 8 }}>
      {packages.map((p) => {
        const active = value === p.id
        return (
          <button
            key={p.id}
            type="button"
            role="radio"
            aria-checked={active}
            onClick={() => onChange?.(p.id)}
            style={{
              display: 'flex',
              justifyContent: 'space-between',
              alignItems: 'center',
              gap: 12,
              padding: '12px 14px',
              borderRadius: 10,
              border: `2px solid ${active ? '#1565C0' : 'rgba(128,128,128,.3)'}`,
              background: active ? 'rgba(21,101,192,.08)' : 'transparent',
              color: 'inherit',
              cursor: 'pointer',
              textAlign: 'left',
              fontSize: 16,
            }}
          >
            <span>
              <b>{p.name}</b>
              <span style={{ display: 'block', fontSize: 13, color: '#607D8B' }}>
                {[`${p.validity} ${t(`pkg.units.${p.validity_unit}`)}`, speed(p.download_kbps), p.data_limit_mb && `${p.data_limit_mb} ${term('MB')}`].filter(Boolean).join(' · ')}
              </span>
            </span>
            <b style={{ whiteSpace: 'nowrap' }}>{money(p.price)}</b>
          </button>
        )
      })}
    </div>
  )
}

// /unpaid — বকেয়ায় বন্ধ লাইনের কাস্টমার যেকোনো http পেজ খুললে রাউটার এখানে পাঠায়
export function Unpaid() {
  const { t } = useTranslation()
  return (
    <div style={{ maxWidth: 520, margin: '32px auto', padding: '0 16px' }}>
      <Card>
        <Result
          status="warning"
          title={t('hotspot.unpaidTitle')}
          subTitle={t('hotspot.unpaidHelp')}
          extra={[
            <Link key="pay" to="/pay">
              <Button type="primary" size="large">
                {t('website.payOnline')}
              </Button>
            </Link>,
            <Link key="login" to="/login">
              <Button size="large">{t('website.customerLogin')}</Button>
            </Link>,
          ]}
        />
      </Card>
    </div>
  )
}
