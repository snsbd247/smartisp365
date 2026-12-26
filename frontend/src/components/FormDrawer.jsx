import { useState } from 'react'
import { App, Button, Drawer, Form, Space } from 'antd'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'

// ডান পাশের ড্রয়ারে ছোট ফর্ম (UI.md §৯)। শুধু দরকারের সময় render করুন: {editing && <FormDrawer … />}
// onSubmit(values) → API কল (axios response ফেরত দেবে); সার্ভারের 422 এরর সংশ্লিষ্ট ঘরের নিচে দেখায়।
export default function FormDrawer({ title, initialValues, onSubmit, onClose, submitText, size = 460, onValuesChange, children }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)

  async function finish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await onSubmit(values)
      message.success(res.data.message)
      onClose()
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Drawer
      open
      title={title}
      onClose={onClose}
      size={size}
      mask={{ closable: false }}
      footer={
        <Space style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <Button onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="primary" loading={saving} onClick={() => form.submit()}>
            {submitText || t('common.save')}
          </Button>
        </Space>
      }
    >
      <Form form={form} layout="vertical" initialValues={initialValues} onFinish={finish} onValuesChange={onValuesChange} autoComplete="off">
        {children}
      </Form>
    </Drawer>
  )
}
