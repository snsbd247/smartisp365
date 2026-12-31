import { useState } from 'react'
import { App, Button, Card, Checkbox, Divider, Form, Input, InputNumber, Skeleton, Space, Switch, Tag, TimePicker, Typography } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'telegram']

// রাতের দৈনিক সারাংশ (আজকের কালেকশন, নতুন/বন্ধ কাস্টমার, বকেয়া, টিকেট, SMS) — চালু/বন্ধ, সময়, এখনই পাঠানো
function DailySummary({ summary, configured }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [busy, setBusy] = useState(null)
  const [on, setOn] = useState(!!summary.daily_summary)
  const [time, setTime] = useState(summary.daily_summary_time || '21:00')

  async function save(sendNow) {
    setBusy(sendNow ? 'send' : 'save')
    try {
      const res = await api.put('/studio/telegram/summary', { daily_summary: on, daily_summary_time: time, send_now: sendNow })
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  return (
    <>
      <Divider style={{ margin: '16px 0 12px' }} />
      <Typography.Text strong>{t('telegram.summaryTitle')}</Typography.Text>
      <Typography.Paragraph type="secondary" style={{ margin: '4px 0 8px' }}>
        {t('telegram.summaryHelp')}
      </Typography.Paragraph>
      <Space wrap>
        <Switch checked={on} onChange={setOn} aria-label={t('telegram.summaryTitle')} />
        <TimePicker format="HH:mm" minuteStep={15} allowClear={false} value={dayjs(time, 'HH:mm')} onChange={(v) => v && setTime(v.format('HH:mm'))} />
        <Button onClick={() => save(false)} loading={busy === 'save'}>
          {t('common.save')}
        </Button>
        <Button disabled={!configured} onClick={() => save(true)} loading={busy === 'send'}>
          {t('telegram.summaryNow')}
        </Button>
      </Space>
    </>
  )
}

// কোন ধরনের খবর যাবে; বাদ দিলেও Studio এর অ্যালার্ট তালিকায় থাকে
function AlertEvents({ events, muted }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [on, setOn] = useState(events.filter((e) => !muted.includes(e)))
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    try {
      const res = await api.put('/studio/telegram/events', { muted: events.filter((e) => !on.includes(e)) })
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Divider style={{ margin: '16px 0 12px' }} />
      <Typography.Text strong>{t('telegram.eventsTitle')}</Typography.Text>
      <Typography.Paragraph type="secondary" style={{ margin: '4px 0 8px' }}>
        {t('telegram.eventsHelp')}
      </Typography.Paragraph>
      <Checkbox.Group value={on} onChange={setOn} options={events.map((value) => ({ value, label: t(`telegram.events.${value}`) }))} style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(190px, 1fr))', gap: 8, marginBottom: 12 }} />
      <Button onClick={save} loading={busy}>
        {t('common.save')}
      </Button>
    </>
  )
}

// গুরুতর অ্যালার্ট অনেকক্ষণ খোলা থাকলে SMS — কত মিনিট পরে, আর কোন নম্বরে
function Escalation({ escalation }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [minutes, setMinutes] = useState(String(escalation.escalate_minutes ?? 15))
  const [mobiles, setMobiles] = useState(escalation.escalate_mobiles || '')
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    try {
      const res = await api.put('/studio/telegram/escalation', { escalate_minutes: Number(minutes) || 0, escalate_mobiles: mobiles })
      message.success(res.data.message)
      queryClient.invalidateQueries({ queryKey: KEY })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Divider style={{ margin: '16px 0 12px' }} />
      <Typography.Text strong>{t('telegram.escTitle')}</Typography.Text>
      <Typography.Paragraph type="secondary" style={{ margin: '4px 0 8px' }}>
        {t('telegram.escHelp')}
      </Typography.Paragraph>
      <Space wrap>
        <InputNumber min={0} max={240} value={Number(minutes)} onChange={(v) => setMinutes(String(v ?? 0))} addonAfter={t('telegram.escMinutes')} style={{ width: 170 }} />
        <Input value={mobiles} onChange={(e) => setMobiles(e.target.value)} placeholder="01XXXXXXXXX, 01YYYYYYYYY" style={{ width: 260 }} />
        <Button onClick={save} loading={busy}>
          {t('common.save')}
        </Button>
      </Space>
    </>
  )
}

export default function TelegramCard() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [busy, setBusy] = useState(null)
  const { data } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/telegram')).data.data })

  async function run(name, request) {
    clearFormErrors(form)
    setBusy(name)
    try {
      const res = await request()
      message.success(res.data.message)
      if (name === 'save') form.resetFields(['bot_token'])
      queryClient.invalidateQueries({ queryKey: KEY })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  return (
    <Card title={t('telegram.title')} extra={data?.configured && <Tag color="success">{t('status.active')}</Tag>} style={{ height: '100%' }}>
      <Typography.Paragraph type="secondary">{t('telegram.help')}</Typography.Paragraph>
      {!data ? (
        <Skeleton active />
      ) : (
        <Form
          form={form}
          layout="vertical"
          initialValues={{ chat_id: data.chat_id }}
          onFinish={(values) => run('save', () => api.put('/studio/telegram', values))}
          autoComplete="off"
        >
          <Form.Item name="bot_token" label={term('Bot token')} rules={[{ required: !data.configured, message: t('login.required') }]}>
            <Input.Password autoComplete="new-password" placeholder={data.configured ? t('telegram.tokenSaved') : '123456789:AA…'} />
          </Form.Item>
          <Form.Item name="chat_id" label={term('Chat ID')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
            <Input placeholder="-1001234567890" />
          </Form.Item>
          <Space wrap>
            <Button type="primary" htmlType="submit" loading={busy === 'save'}>
              {t('common.save')}
            </Button>
            <Button disabled={!data.configured} loading={busy === 'test'} onClick={() => run('test', () => api.post('/studio/telegram/test'))}>
              {t('telegram.sendTest')}
            </Button>
          </Space>
        </Form>
      )}
      {data?.summary && can('health.manage') && <DailySummary summary={data.summary} configured={data.configured} />}
      {data?.events && can('health.manage') && <AlertEvents events={data.events} muted={data.muted} />}
      {data?.escalation && can('health.manage') && <Escalation escalation={data.escalation} />}
    </Card>
  )
}
