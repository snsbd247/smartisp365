import { useState } from 'react'
import { App, Button, Form, Input, Modal, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { term } from '@/utils/bangla'

// সেকেন্ডারি মোবাইল: কাস্টমার নিজে যে একটা তথ্য যোগ বা বদল করতে পারে। SMS চালু থাকলে নতুন নম্বরে কোড যায়
export default function AltMobile() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { user, refresh } = useAuth()
  const [form] = Form.useForm()
  const [open, setOpen] = useState(false)
  const [sentTo, setSentTo] = useState(null)
  const [saving, setSaving] = useState(false)

  function close() {
    setOpen(false)
    setSentTo(null)
  }

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.post('/customer/alt-mobile', { mobile: sentTo ?? values.mobile, code: sentTo ? values.code : undefined })
      message.success(res.data.message)
      if (res.data.data.code_sent) setSentTo(values.mobile)
      else {
        await refresh()
        close()
      }
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      {user.alt_mobile || '—'}{' '}
      <Button size="small" onClick={() => setOpen(true)}>
        {t(user.alt_mobile ? 'portal.change' : 'sreq.addMobile')}
      </Button>
      <Modal
        open={open}
        destroyOnHidden
        title={t('cust.altMobile')}
        okText={t(sentTo ? 'sreq.confirmCode' : 'common.save')}
        cancelText={t('common.cancel')}
        confirmLoading={saving}
        onOk={() => form.submit()}
        onCancel={close}
      >
        <Form form={form} layout="vertical" preserve={false} onFinish={save}>
          {sentTo ? (
            <>
              <Typography.Paragraph>{t('sreq.codeSent', { mobile: sentTo })}</Typography.Paragraph>
              <Form.Item name="code" label={t('sreq.code')} rules={[{ required: true, message: t('login.required') }]}>
                <Input autoFocus inputMode="numeric" maxLength={6} autoComplete="one-time-code" />
              </Form.Item>
            </>
          ) : (
            <Form.Item name="mobile" label={t('sreq.newMobile')} extra={t('sreq.altHelp')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
              <Input autoFocus inputMode="tel" maxLength={16} placeholder={term('01XXXXXXXXX')} />
            </Form.Item>
          )}
        </Form>
      </Modal>
    </>
  )
}
