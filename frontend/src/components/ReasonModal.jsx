import { useState } from 'react'
import { Input, Modal, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAction } from '@/hooks/useAction'

// কারণ লিখে করতে হয় এমন কাজ (বাতিল, আবার খোলা …)। request(reason) → API কল
export default function ReasonModal({ title, help, okText, danger = false, required = true, placeholder, request, onClose }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [reason, setReason] = useState('')
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    const res = await run(() => request(reason.trim()))
    setSaving(false)
    if (res) onClose(res)
  }

  return (
    <Modal
      open
      title={title}
      okText={okText || t('common.yes')}
      cancelText={t('common.cancel')}
      confirmLoading={saving}
      okButtonProps={{ danger, disabled: required && !reason.trim() }}
      onOk={save}
      onCancel={() => onClose()}
    >
      {help && <Typography.Paragraph type="secondary">{help}</Typography.Paragraph>}
      <Input.TextArea autoFocus rows={3} maxLength={500} value={reason} placeholder={placeholder || t('field.reason')} aria-label={t('field.reason')} onChange={(e) => setReason(e.target.value)} />
    </Modal>
  )
}
