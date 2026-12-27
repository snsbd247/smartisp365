import { useState } from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { Alert, Button, Card, Form, Input, Typography } from 'antd'
import { LockOutlined, MessageOutlined, SafetyOutlined, UserOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import api, { apiErrorMessage } from '@/api/client'
import { useCompany } from '@/hooks/useCompany'
import FullPageSpin from './FullPageSpin'
import LanguageSwitch from './LanguageSwitch'
import { term } from '@/utils/bangla'

// কোড দিয়ে লগিন (কাস্টমার পোর্টাল): আইডি/মোবাইল → মোবাইলে ৬ অঙ্কের কোড → লগিন
function OtpForm({ run, submitting, onBack }) {
  const { t } = useTranslation()
  const { sendOtp, otpLogin } = useAuth()
  const [sent, setSent] = useState(null) // { login, to }

  const send = (id) =>
    run(async () => {
      const res = await sendOtp(id.trim())
      setSent({ login: id.trim(), to: res.data?.to })
    })

  return sent ? (
    <Form key="otp-code" layout="vertical" onFinish={({ code }) => run(() => otpLogin(sent.login, code))} requiredMark={false}>
      <Alert type="success" showIcon title={t('login.otpSent', { to: sent.to })} style={{ marginBottom: 16 }} />
      <Form.Item
        name="code"
        label={t('login.otpCode')}
        rules={[
          { required: true, message: t('login.required') },
          { pattern: /^\d{6}$/, message: t('login.codeSixDigits') },
        ]}
      >
        <Input prefix={<SafetyOutlined />} size="large" maxLength={6} inputMode="numeric" autoComplete="one-time-code" autoFocus />
      </Form.Item>
      <Button type="primary" htmlType="submit" block size="large" loading={submitting}>
        {t('login.submit')}
      </Button>
      <Button type="link" block onClick={() => send(sent.login)} disabled={submitting} style={{ marginTop: 8 }}>
        {t('login.otpResend')}
      </Button>
      <Button type="link" block onClick={() => setSent(null)}>
        {t('login.back')}
      </Button>
    </Form>
  ) : (
    <Form key="otp-login" layout="vertical" onFinish={({ login: id }) => send(id)} requiredMark={false} size="large">
      <Form.Item name="login" label={t('login.customerIdOrMobile')} extra={t('login.otpHelp')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input prefix={<UserOutlined />} placeholder={term('01XXXXXXXXX')} autoComplete="username" autoFocus />
      </Form.Item>
      <Button type="primary" htmlType="submit" block size="large" loading={submitting}>
        {t('login.otpSend')}
      </Button>
      <Button type="link" block onClick={onBack} style={{ marginTop: 8 }}>
        {t('login.withPassword')}
      </Button>
    </Form>
  )
}

// চারটি লগিন পেজ একই ডিজাইনের (UI.md "লগিন পেজের নিয়ম")।
// কোনো লগিন পেজে অন্য প্যানেলের লিংক থাকবে না।
// otp = কাস্টমার পোর্টাল: SMS চালু থাকলে "মোবাইলে কোড দিয়ে লগিন"
export default function LoginPage({ title, loginLabel, loginPlaceholder, background, footer, large, otp = false, passwordHelp }) {
  const { t } = useTranslation()
  const { user, loading, paths, login, verifyTwoFactor } = useAuth()
  const location = useLocation()
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const [twoFactor, setTwoFactor] = useState(false)
  const [withOtp, setWithOtp] = useState(false)
  const company = useCompany()
  const { data: options } = useQuery({
    queryKey: ['auth-options', paths.api],
    queryFn: async () => (await api.get(`${paths.api}/options`)).data.data,
    enabled: otp,
    staleTime: 300_000,
  })

  if (loading) return <FullPageSpin />
  // লগিন সফল হলে user সেট হয়ে এখান থেকেই যায়: আগে যে পেজে যেতে চেয়েছিল সেখানে, না হলে হোমে
  if (user) {
    const from = location.state?.from
    return <Navigate to={from && from !== paths.login ? from : paths.home} replace />
  }

  async function run(fn) {
    setError(null)
    setSubmitting(true)
    try {
      await fn()
    } catch (e) {
      // 2FA ধাপের সময় শেষ (419) হলে আবার প্রথম ধাপ
      if (twoFactor && e.response?.status === 419) setTwoFactor(false)
      setError(apiErrorMessage(e, t('login.failed')))
    } finally {
      setSubmitting(false)
    }
  }

  const onLogin = ({ login: id, password }) =>
    run(async () => {
      const res = await login(id.trim(), password)
      if (res.twoFactorRequired) setTwoFactor(true)
    })

  const onCode = ({ code }) =>
    run(() => verifyTwoFactor(code))

  const size = large ? 'large' : 'middle'

  return (
    <div
      style={{
        minHeight: '100vh',
        display: 'grid',
        placeItems: 'center',
        background: background || 'linear-gradient(135deg, #0D47A1 0%, #1565C0 50%, #00838F 100%)',
        padding: 16,
      }}
    >
      <Card style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <LanguageSwitch />
        </div>
        {/* লোগো থাকলে শুধু লোগো, না থাকলে শুধু নাম */}
        {company.logo ? (
          <img src={company.logo} alt={company.name} style={{ display: 'block', margin: '8px auto 12px', maxHeight: 72, maxWidth: 240 }} />
        ) : (
          <Typography.Title level={3} style={{ textAlign: 'center', marginTop: 8, marginBottom: 4 }}>
            {company.name}
          </Typography.Title>
        )}
        <Typography.Paragraph type="secondary" style={{ textAlign: 'center' }}>
          {twoFactor ? t('login.twoFactorTitle') : t(title)}
        </Typography.Paragraph>

        {error && <Alert type="error" showIcon title={error} style={{ marginBottom: 16 }} />}

        {withOtp && !twoFactor ? (
          <OtpForm
            run={run}
            submitting={submitting}
            onBack={() => {
              setError(null)
              setWithOtp(false)
            }}
          />
        ) : twoFactor ? (
          <Form key="2fa" layout="vertical" onFinish={onCode} requiredMark={false}>
            <Form.Item
              name="code"
              label={t('login.twoFactorCode')}
              extra={t('login.twoFactorHelp')}
              rules={[
                { required: true, message: t('login.required') },
                { pattern: /^\d{6}$/, message: t('login.codeSixDigits') },
              ]}
            >
              <Input
                prefix={<SafetyOutlined />}
                size="large"
                maxLength={6}
                inputMode="numeric"
                autoComplete="one-time-code"
                autoFocus
              />
            </Form.Item>
            <Button type="primary" htmlType="submit" block size="large" loading={submitting}>
              {t('login.verify')}
            </Button>
            <Button type="link" block onClick={() => setTwoFactor(false)} style={{ marginTop: 8 }}>
              {t('login.back')}
            </Button>
          </Form>
        ) : (
          <Form key="login" layout="vertical" onFinish={onLogin} initialValues={{ login: location.state?.login ?? undefined }} requiredMark={false} size={size}>
            <Form.Item
              name="login"
              label={t(loginLabel)}
              rules={[{ required: true, whitespace: true, message: t('login.required') }]}
            >
              <Input prefix={<UserOutlined />} placeholder={term(loginPlaceholder)} autoComplete="username" autoFocus />
            </Form.Item>
            <Form.Item name="password" label={t('login.password')} extra={passwordHelp && t(passwordHelp)} rules={[{ required: true, message: t('login.required') }]}>
              <Input.Password prefix={<LockOutlined />} autoComplete="current-password" />
            </Form.Item>
            <Button type="primary" htmlType="submit" block size="large" loading={submitting}>
              {t('login.submit')}
            </Button>
            {options?.otp && (
              <Button
                block
                size="large"
                icon={<MessageOutlined />}
                onClick={() => {
                  setError(null)
                  setWithOtp(true)
                }}
                style={{ marginTop: 12 }}
              >
                {t('login.withOtp')}
              </Button>
            )}
          </Form>
        )}
        {footer && !twoFactor && <div style={{ marginTop: 16, textAlign: 'center' }}>{footer}</div>}
      </Card>
    </div>
  )
}
