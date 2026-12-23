import { useState } from 'react'
import { App, Button, Form, Input } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import { apiErrorMessage, formErrors } from '@/api/client'

// strong = স্টাফ প্যানেল (কমপক্ষে ৮ অক্ষর, অক্ষর + সংখ্যা); কাস্টমার: কমপক্ষে ৬ অক্ষর
// needCurrent = false: কাস্টমার শুধু কোড দিয়ে ঢুকেছে, আগের পাসওয়ার্ড নেই
export default function ChangePasswordForm({ strong = true, needCurrent = true }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { changePassword, refresh } = useAuth()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const min = strong ? 8 : 6

  async function onFinish(values) {
    setSaving(true)
    try {
      message.success(await changePassword(values))
      form.resetFields()
      if (!needCurrent) refresh()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  const rules = [
    { required: true, message: t('login.required') },
    { min, message: t('profile.passwordMin', { min }) },
  ]
  if (strong) {
    rules.push({ pattern: /^(?=.*[A-Za-z])(?=.*\d).+$/, message: t('profile.passwordMix') })
  }

  return (
    <Form form={form} layout="vertical" onFinish={onFinish} requiredMark={false} style={{ maxWidth: 400 }}>
      {needCurrent && (
        <Form.Item name="current_password" label={t('profile.currentPassword')} rules={[{ required: true, message: t('login.required') }]}>
          <Input.Password autoComplete="current-password" />
        </Form.Item>
      )}
      <Form.Item name="password" label={t('profile.newPassword')} rules={rules} hasFeedback>
        <Input.Password autoComplete="new-password" />
      </Form.Item>
      <Form.Item
        name="password_confirmation"
        label={t('profile.confirmPassword')}
        dependencies={['password']}
        hasFeedback
        rules={[
          { required: true, message: t('login.required') },
          ({ getFieldValue }) => ({
            validator: (_, v) =>
              !v || getFieldValue('password') === v ? Promise.resolve() : Promise.reject(new Error(t('profile.passwordMismatch'))),
          }),
        ]}
      >
        <Input.Password autoComplete="new-password" />
      </Form.Item>
      <Button type="primary" htmlType="submit" loading={saving}>
        {t('profile.changePassword')}
      </Button>
    </Form>
  )
}
