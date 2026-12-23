import { useState } from 'react'
import { Input, Modal, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAction } from '@/hooks/useAction'
import { isActiveTicket, moveLabel } from './constants'

// অবস্থা বদলের নোট: সমাধান ও আবার খোলায় নোট বাধ্যতামূলক (backend একই নিয়ম মানে)
export default function MoveModal({ ticket, to, url, onClose }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [note, setNote] = useState('')
  const [saving, setSaving] = useState(false)
  const reopen = to === 'open' && !isActiveTicket(ticket)
  const required = to === 'resolved' || reopen

  async function save() {
    setSaving(true)
    const res = await run(() => api.post(url, { status: to, note: note.trim() || null }))
    setSaving(false)
    if (res) onClose()
  }

  return (
    <Modal
      open
      title={`${moveLabel(ticket.status, to, t)} — ${ticket.number}`}
      okText={moveLabel(ticket.status, to, t)}
      cancelText={t('common.cancel')}
      confirmLoading={saving}
      okButtonProps={{ disabled: required && !note.trim() }}
      onOk={save}
      onCancel={onClose}
    >
      <Typography.Paragraph type="secondary">{t(`ticket.moveHelp.${reopen ? 'reopen' : to}`)}</Typography.Paragraph>
      <Input.TextArea
        autoFocus
        rows={3}
        maxLength={1000}
        value={note}
        onChange={(e) => setNote(e.target.value)}
        placeholder={t(required ? 'ticket.noteRequired' : 'ticket.noteOptional')}
      />
    </Modal>
  )
}
