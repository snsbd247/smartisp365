import { useState } from 'react'
import { App, Button, Card, Form, Input, Skeleton, Space, Tag, Typography } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'

const KEY = ['studio', 'telegram']

export default function TelegramCard() {
  const { t } = useTranslation()
  const { message } = App.useApp()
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
          <Form.Item name="bot_token" label="Bot token" rules={[{ required: !data.configured, message: t('login.required') }]}>
            <Input.Password autoComplete="new-password" placeholder={data.configured ? t('telegram.tokenSaved') : '123456789:AA…'} />
          </Form.Item>
          <Form.Item name="chat_id" label="Chat ID" rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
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
    </Card>
  )
}
