import { useState } from 'react'
import { Button, Input, Space, Switch, Typography } from 'antd'
import { SendOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAction } from '@/hooks/useAction'
import { appendFiles } from './constants'
import TicketUpload from './TicketUpload'

// মন্তব্য ও ছবি যোগ। url = POST এর ঠিকানা।
// canPublic = true (Studio) হলে "কাস্টমার/রিসেলার দেখতে পাবে" সুইচ — ডিফল্ট শুধু অফিসের নোট।
export default function CommentBox({ url, canPublic = false, placeholder }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [body, setBody] = useState('')
  const [files, setFiles] = useState([])
  const [isPublic, setPublic] = useState(false)
  const [saving, setSaving] = useState(false)
  const empty = !body.trim() && files.length === 0

  async function submit() {
    if (empty) return
    setSaving(true)
    const form = new FormData()
    if (body.trim()) form.append('body', body.trim())
    if (canPublic) form.append('internal', isPublic ? '0' : '1')
    await appendFiles(form, files)
    const res = await run(() => api.post(url, form))
    setSaving(false)
    if (res) {
      setBody('')
      setFiles([])
      setPublic(false)
    }
  }

  return (
    <div>
      <Input.TextArea
        value={body}
        onChange={(e) => setBody(e.target.value)}
        rows={3}
        maxLength={5000}
        placeholder={placeholder || t('ticket.commentPlaceholder')}
      />
      <div style={{ marginTop: 8 }}>
        <TicketUpload value={files} onChange={setFiles} />
      </div>
      <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
        {canPublic ? (
          <Space size={6}>
            <Switch size="small" checked={isPublic} onChange={setPublic} />
            <Typography.Text type={isPublic ? undefined : 'secondary'}>{t(isPublic ? 'ticket.publicOn' : 'ticket.publicOff')}</Typography.Text>
          </Space>
        ) : (
          <span />
        )}
        <Button type="primary" icon={<SendOutlined />} loading={saving} disabled={empty} onClick={submit}>
          {t('ticket.send')}
        </Button>
      </div>
    </div>
  )
}
