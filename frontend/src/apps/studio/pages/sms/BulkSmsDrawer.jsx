import { useState } from 'react'
import { Alert, App, Button, Drawer, Space, Typography } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import SmsComposer from './SmsComposer'
import { BULK_VARS } from './constants'

// তালিকায় বাছা কাস্টমারদের SMS: লেখা, তারপর কয়জন ও কত ভাগ দেখে পাঠানো। text = শুরুর লেখা
export default function BulkSmsDrawer({ customers, text = '', onDone, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [body, setBody] = useState(text)
  const [preview, setPreview] = useState(null)
  const [busy, setBusy] = useState(false)
  const { data: summary } = useQuery({ queryKey: ['studio', 'sms-summary'], queryFn: async () => (await api.get('/studio/sms/summary')).data.data })

  async function call(action, done) {
    setBusy(true)
    try {
      const res = await api.post(`/studio/sms/${action}`, { mode: 'customers', filter: { ids: customers.map((c) => c.id) }, body })
      done(res.data)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const send = () =>
    call('send', (res) => {
      message.success(res.message)
      queryClient.invalidateQueries({ queryKey: ['studio', 'sms-logs'] })
      onDone?.()
      onClose()
    })

  return (
    <Drawer
      open
      size={520}
      title={`${t('sms.sendTo')} (${customers.length})`}
      onClose={onClose}
      footer={
        <Space style={{ justifyContent: 'flex-end', width: '100%' }}>
          <Button onClick={onClose}>{t('common.cancel')}</Button>
          {preview ? (
            <Button type="primary" loading={busy} disabled={!preview.count} onClick={send}>
              {t('sms.send')}
            </Button>
          ) : (
            <Button type="primary" loading={busy} disabled={!body.trim()} onClick={() => call('preview', (res) => setPreview(res.data))}>
              {t('sms.preview')}
            </Button>
          )}
        </Space>
      }
    >
      {summary && !summary.live && <Alert type="warning" showIcon title={t('sms.testMode')} style={{ marginBottom: 16 }} />}
      <SmsComposer
        templates
        vars={BULK_VARS}
        value={body}
        onChange={(v) => {
          setBody(v)
          setPreview(null)
        }}
      />
      {preview && (
        <Alert
          type={preview.count ? 'info' : 'warning'}
          style={{ marginTop: 16 }}
          title={preview.count ? `${t('sms.recipients')}: ${preview.count} · ${t('sms.totalParts')}: ${preview.total_parts}` : t('sms.nobody')}
          description={preview.sample && <Typography.Text style={{ whiteSpace: 'pre-wrap' }}>{preview.sample}</Typography.Text>}
        />
      )}
    </Drawer>
  )
}
