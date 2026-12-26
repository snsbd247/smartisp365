import { useRef, useState } from 'react'
import { App, Form, Input, Modal, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'

// লগ খোঁজার আগে আবার 2FA কোড: সার্ভার 423 দিলে কোড চায়, ঠিক হলে একই অনুরোধ আবার পাঠায়।
// const { guard, unlockModal } = useUnlock(); const res = await guard(() => api.post(...)) — বাতিল করলে null
export function useUnlock() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [code, setCode] = useState('')
  const waiting = useRef(null)

  async function guard(request) {
    try {
      return await request()
    } catch (e) {
      if (e.response?.status !== 423) throw e
      if ((await unlockReason(e)) === 'setup') {
        message.warning(t('btrc.needTwoFactor'), 6)
        return null
      }
      setCode('')
      setOpen(true)
      const ok = await new Promise((resolve) => (waiting.current = resolve))
      return ok ? request() : null
    }
  }

  function close(ok) {
    setOpen(false)
    waiting.current?.(ok)
    waiting.current = null
  }

  async function submit(value = code) {
    if (!/^\d{6}$/.test(value) || busy) return
    setBusy(true)
    try {
      await api.post('/studio/btrc/unlock', { code: value })
      close(true)
    } catch (e) {
      message.error(apiErrorMessage(e))
      setCode('')
    } finally {
      setBusy(false)
    }
  }

  const unlockModal = (
    <Modal open={open} title={t('btrc.unlockTitle')} okText={t('btrc.unlock')} cancelText={t('common.cancel')} confirmLoading={busy} onCancel={() => close(false)} onOk={() => submit()} width={400} destroyOnHidden>
      <Typography.Paragraph>{t('btrc.unlockHelp')}</Typography.Paragraph>
      <Form.Item style={{ textAlign: 'center', marginBottom: 0 }}>
        <Input.OTP length={6} value={code} autoFocus onChange={(v) => { setCode(v); submit(v) }} aria-label={t('btrc.unlockTitle')} />
      </Form.Item>
    </Modal>
  )

  return { guard, unlockModal }
}

// Excel ডাউনলোডে এরর আসে ফাইল হিসেবে, তাই পড়ে দেখতে হয়
async function unlockReason(e) {
  let data = e.response.data
  if (data instanceof Blob) data = JSON.parse(await data.text().catch(() => '{}'))
  return data?.errors?.unlock?.[0]
}
