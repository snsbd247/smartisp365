import { useEffect, useRef, useState } from 'react'
import { Alert, Button, Form, Input, InputNumber, Modal, Skeleton, Space, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useDeviceCommands } from '@/hooks/useDeviceCommands'

const URL = '/studio/network/devices'
// ONU বাছা থাকলে এই ঘরগুলো সার্ভার নিজেই ধরে নেয়, তাই চাওয়া হয় না
const FROM_ONU = ['slot', 'pon', 'onu', 'sn', 'mac', 'name']
const LENGTHS = { slot: 10, pon: 10, onu: 10, sn: 32, mac: 32, name: 40, profile: 40 }
const MUST = ['pon', 'onu', 'vlan']
const WAIT_MS = 3000
const WAIT_TRIES = 20

/**
 * OLT এর কমান্ড লাইনে ONU এর কাজ: দরকারি ঘর চাওয়া → কমান্ড দেখানো → পাঠানো → OLT এর উত্তর।
 * onu দিলে (তালিকা/ডিটেইল থেকে) তার পোর্ট, নম্বর, সিরিয়াল ইত্যাদি সার্ভার নিজেই বসায়।
 */
export default function OnuCommandModal({ device, action, onu, onClose }) {
  const { t } = useTranslation()
  const { data: meta } = useDeviceCommands()
  const [asked, setAsked] = useState(null)
  const title = `${t(`olt.cmd.actions.${action}`)} — ${device.name}`
  const ask = (meta?.needs?.[action] ?? []).filter((f) => !onu || !FROM_ONU.includes(f))

  if (!meta) {
    return (
      <Modal open title={title} onCancel={onClose} footer={null}>
        <Skeleton active />
      </Modal>
    )
  }
  if (!asked && ask.length) return <AskModal title={title} action={action} fields={ask} onDone={setAsked} onClose={onClose} />
  return <SendModal device={device} action={action} title={title} values={{ ...(onu ? { onu_id: onu.id } : {}), ...asked }} onClose={onClose} />
}

// কমান্ডে যে ঘরগুলো বসবে সেগুলো চাওয়া
function AskModal({ title, action, fields, onDone, onClose }) {
  const { t } = useTranslation()
  const [form] = Form.useForm()
  return (
    <Modal open title={title} okText={t('olt.cmd.next')} cancelText={t('common.cancel')} onOk={() => form.submit()} onCancel={onClose}>
      <Typography.Paragraph type="secondary">{t(`olt.cmd.help.${action}`)}</Typography.Paragraph>
      <Form form={form} layout="vertical" autoComplete="off" onFinish={onDone}>
        {fields.map((field) => (
          <Form.Item
            key={field}
            name={field}
            label={t(`olt.cmd.fields.${field}`)}
            extra={field === 'profile' ? t('olt.cmd.profileHelp') : undefined}
            rules={MUST.includes(field) ? [{ required: true, message: t('login.required') }] : []}
          >
            {field === 'vlan' ? (
              <InputNumber min={1} max={4094} precision={0} style={{ width: '100%' }} />
            ) : (
              <Input maxLength={LENGTHS[field]} placeholder={t(`olt.cmd.hints.${field}`)} />
            )}
          </Form.Item>
        ))}
      </Form>
    </Modal>
  )
}

// আগে দেখানো, তারপর পাঠানো, তারপর ফলের জন্য অপেক্ষা
function SendModal({ device, action, title, values, onClose }) {
  const { t } = useTranslation()
  const url = `${URL}/${device.id}/onu-command`
  const [preview, setPreview] = useState(null) // { commands } বা { error }
  const [busy, setBusy] = useState(false)
  const [sentAt, setSentAt] = useState(null)
  const [result, setResult] = useState(null)
  const [over, setOver] = useState(false) // অপেক্ষা শেষ
  const before = useRef(null) // পাঠানোর আগের ফলের সময়, যাতে পুরোনোটা না দেখায়
  const [body] = useState(() => ({ ...values, action })) // একবার খোলার পর আর বদলায় না

  useEffect(() => {
    let live = true
    api
      .post(url, { ...body, preview: true })
      .then(({ data }) => live && setPreview({ commands: data.data.commands }))
      .catch((e) => live && setPreview({ error: apiErrorMessage(e) }))
    return () => {
      live = false
    }
  }, [url, body])

  // পাঠানোর পর ৩ সেকেন্ড পর পর, সর্বোচ্চ ২০ বার ফল দেখা
  useEffect(() => {
    if (!sentAt) return undefined
    let tries = 0
    const timer = setInterval(async () => {
      tries += 1
      const got = await api
        .get(url)
        .then(({ data }) => data.data)
        .catch(() => null)
      if (got && got.at !== before.current) {
        setResult(got)
        setOver(true)
        clearInterval(timer)
      } else if (tries >= WAIT_TRIES) {
        setOver(true)
        clearInterval(timer)
      }
    }, WAIT_MS)
    return () => clearInterval(timer)
  }, [sentAt, url])

  async function send() {
    setBusy(true)
    before.current = await api
      .get(url)
      .then(({ data }) => data.data?.at ?? null)
      .catch(() => null)
    try {
      await api.post(url, body)
      setSentAt(Date.now())
    } catch (e) {
      setPreview({ error: apiErrorMessage(e) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open
      width={640}
      title={title}
      onCancel={onClose}
      footer={
        sentAt ? (
          <Button onClick={onClose}>{t('common.close')}</Button>
        ) : (
          <Space>
            <Button onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="primary" danger={action === 'deregister'} loading={busy} disabled={!preview?.commands} onClick={send}>
              {t('olt.cmd.send')}
            </Button>
          </Space>
        )
      }
    >
      {!preview && <Skeleton active />}
      {preview?.error && <Alert type="error" showIcon title={preview.error} />}
      {preview?.commands && (
        <>
          <Typography.Text type="secondary">{t('olt.cmd.preview')}</Typography.Text>
          <pre style={{ marginTop: 8, maxHeight: 240, overflow: 'auto', fontSize: 12 }}>{preview.commands.join('\n')}</pre>
        </>
      )}
      {sentAt && !over && <Alert type="info" showIcon style={{ marginTop: 12 }} title={t('olt.cmd.waiting')} />}
      {over && !result && <Alert type="warning" showIcon style={{ marginTop: 12 }} title={t('olt.cmd.noResult')} />}
      {result && (
        <div style={{ marginTop: 12 }}>
          <Typography.Text strong>{t('olt.cmd.result')}</Typography.Text>
          {result.error && <Alert type="error" showIcon style={{ margin: '8px 0' }} title={result.error} />}
          <pre style={{ marginTop: 8, maxHeight: 280, overflow: 'auto', fontSize: 12, color: result.error ? '#cf1322' : undefined }}>
            {result.transcript || t('olt.cmd.nothing')}
          </pre>
        </div>
      )}
    </Modal>
  )
}
