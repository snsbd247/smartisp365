import { useState } from 'react'
import { App, Button, Input, Modal, Tag, Typography } from 'antd'
import { CheckCircleFilled, SafetyOutlined } from '@ant-design/icons'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import SmsComposer from '../sms/SmsComposer'

const VARS = ['name', 'code', 'due', 'expiry', 'package', 'company', 'hotline']

// প্রোফাইল থেকে একজন কাস্টমারকে SMS ({চলক} তার তথ্যে বসে)
export function SendSmsModal({ customer, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [body, setBody] = useState('')
  const [saving, setSaving] = useState(false)

  async function send() {
    setSaving(true)
    try {
      const res = await api.post('/studio/sms/send', { mode: 'customer', customer_id: customer.id, body })
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: ['studio', 'sms-logs'] })
      onClose()
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal
      open
      title={`${t('sms.sendTo')} — ${customer.name} (${customer.mobile})`}
      okText={t('sms.send')}
      cancelText={t('common.cancel')}
      okButtonProps={{ disabled: !body.trim() }}
      confirmLoading={saving}
      onOk={send}
      onCancel={onClose}
    >
      <SmsComposer value={body} onChange={setBody} vars={VARS} templates />
    </Modal>
  )
}

// মোবাইল যাচাই: কাস্টমারের মোবাইলে কোড যায়, কাস্টমার ফোনে বলে, অফিস বসায়
export function MobileVerify({ customer }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(false)
  const [sent, setSent] = useState(false)
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)

  if (customer.mobile_verified_at) {
    return (
      <Tag color="success" icon={<CheckCircleFilled />} title={t('cust.mobileVerifiedAt')}>
        {t('cust.mobileVerified')}
      </Tag>
    )
  }
  if (!can('customers.manage')) return null

  async function call(request, done) {
    setBusy(true)
    try {
      const res = await request()
      message.success(res.data.message)
      done()
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const close = () => {
    setOpen(false)
    setSent(false)
    setCode('')
  }

  return (
    <>
      <Button size="small" type="link" icon={<SafetyOutlined />} onClick={() => setOpen(true)} style={{ paddingInline: 4 }}>
        {t('cust.verifyMobile')}
      </Button>
      {open && (
        <Modal
          open
          title={`${t('cust.verifyMobile')} — ${customer.mobile}`}
          onCancel={close}
          okText={sent ? t('login.verify') : t('login.otpSend')}
          cancelText={t('common.cancel')}
          confirmLoading={busy}
          okButtonProps={{ disabled: sent && !/^\d{6}$/.test(code) }}
          onOk={() =>
            sent
              ? call(
                  () => api.post(`/studio/customers/${customer.id}/mobile-verify`, { code }),
                  () => {
                    queryClient.invalidateQueries({ queryKey: ['studio', 'customer'] })
                    close()
                  },
                )
              : call(() => api.post(`/studio/customers/${customer.id}/mobile-otp`), () => setSent(true))
          }
        >
          <Typography.Paragraph type="secondary">{t(sent ? 'cust.verifyAskCode' : 'cust.verifyHelp')}</Typography.Paragraph>
          {sent && (
            <Input
              autoFocus
              size="large"
              maxLength={6}
              inputMode="numeric"
              placeholder="______"
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
              style={{ letterSpacing: 6, maxWidth: 200 }}
            />
          )}
        </Modal>
      )}
    </>
  )
}
