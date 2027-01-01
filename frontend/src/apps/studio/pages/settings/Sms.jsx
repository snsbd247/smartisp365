import { useState } from 'react'
import { Alert, App, Button, Card, Col, Form, Input, Radio, Result, Row, Select, Skeleton, Space, Switch, Table, Tag, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined, SendOutlined, WalletOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { useAction } from '@/hooks/useAction'
import { smsInfo } from '@/utils/sms'
import SmsComposer from '../sms/SmsComposer'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'sms-settings']
const BULK_VARS = ['name', 'code', 'due', 'expiry', 'package', 'company', 'hotline']

// প্রোভাইডার: টেস্ট মোড, BulkSMSBD, sms.net.bd, নিজের HTTP API; মেয়াদের রিমাইন্ডার কত দিন আগে
function ProviderCard({ data }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const driver = Form.useWatch('driver', form) ?? data.settings.driver

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.put('/studio/sms-settings', values)
      message.success(res.data.message)
      form.resetFields(['api_key'])
      queryClient.invalidateQueries({ queryKey: ['studio'] })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card title={t('smsSet.provider')} extra={<Tag color={data.live ? 'success' : 'warning'}>{t(data.live ? 'smsSet.live' : 'smsSet.testMode')}</Tag>}>
      <Form form={form} layout="vertical" initialValues={data.settings} onFinish={save} autoComplete="off">
        <Form.Item name="driver" label={t('smsSet.driver')}>
          <Radio.Group options={data.drivers.map((d) => ({ value: d, label: t(`smsSet.drivers.${d}`, d) }))} />
        </Form.Item>
        {driver === 'log' ? (
          <Alert type="info" showIcon title={t('smsSet.testHelp')} style={{ marginBottom: 16 }} />
        ) : (
          <>
            <Form.Item name="api_key" label={term('API key')} extra={data.has_key ? t('smsSet.keySaved') : undefined}>
              <Input.Password autoComplete="new-password" placeholder={data.has_key ? '••••••••' : ''} />
            </Form.Item>
            <Form.Item name="sender_id" label={t('smsSet.senderId')} extra={t('smsSet.senderHelp')}>
              <Input maxLength={30} />
            </Form.Item>
          </>
        )}
        {driver === 'custom' && (
          <>
            <Form.Item name="custom_url" label={t('smsSet.customUrl')} extra={t('smsSet.customUrlHelp')}>
              <Input placeholder="https://api.example.com/send?key={api_key}&to={to}&msg={message}&from={sender}" />
            </Form.Item>
            <Row gutter={12}>
              <Col span={10}>
                <Form.Item name="custom_method" label={t('smsSet.method')}>
                  <Select options={['GET', 'POST'].map((value) => ({ value, label: value }))} />
                </Form.Item>
              </Col>
              <Col span={14}>
                <Form.Item name="custom_success" label={t('smsSet.successText')} extra={t('smsSet.successHelp')}>
                  <Input maxLength={100} />
                </Form.Item>
              </Col>
            </Row>
          </>
        )}
        {driver === 'whatsapp' && (
          <>
            <Form.Item name="whatsapp_phone_id" label={t('smsSet.waPhoneId')} extra={t('smsSet.waPhoneHelp')}>
              <Input maxLength={40} style={{ maxWidth: 320 }} />
            </Form.Item>
            <Row gutter={12}>
              <Col span={14}>
                <Form.Item name="whatsapp_template" label={t('smsSet.waTemplate')} extra={t('smsSet.waTemplateHelp')}>
                  <Input maxLength={80} />
                </Form.Item>
              </Col>
              <Col span={10}>
                <Form.Item name="whatsapp_lang" label={t('smsSet.waLang')}>
                  <Input maxLength={10} placeholder="bn" />
                </Form.Item>
              </Col>
            </Row>
          </>
        )}
        <Form.Item name="expiry_reminder_days" label={t('smsSet.reminderDays')} extra={t('smsSet.reminderHelp')}>
          <Input placeholder="7,3,1" style={{ width: 200 }} />
        </Form.Item>
        <Button type="primary" htmlType="submit" loading={saving}>
          {t('common.save')}
        </Button>
      </Form>
    </Card>
  )
}

// টেস্ট SMS (সাথে সাথে ফল) ও ব্যালেন্স
function TestCard({ live }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [busy, setBusy] = useState(null)
  const [balance, setBalance] = useState(null)

  async function test(values) {
    setBusy('test')
    try {
      const res = await api.post('/studio/sms-settings/test', values)
      message.success(res.data.message)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  async function checkBalance() {
    setBusy('balance')
    try {
      setBalance((await api.get('/studio/sms-settings/balance')).data.data.balance)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(null)
    }
  }

  return (
    <Card title={t('smsSet.testTitle')} style={{ marginBottom: 16 }}>
      <Form form={form} layout="vertical" onFinish={test} requiredMark={false}>
        <Form.Item name="to" label={t('login.mobile')} rules={[{ required: true, message: t('login.required') }]}>
          <Input placeholder={term('01XXXXXXXXX')} inputMode="tel" />
        </Form.Item>
        <Form.Item name="body" label={t('sms.message')} extra={t('smsSet.testBodyHelp')}>
          <Input.TextArea rows={2} maxLength={500} />
        </Form.Item>
        <Space wrap>
          <Button type="primary" htmlType="submit" icon={<SendOutlined />} loading={busy === 'test'}>
            {t('smsSet.sendTest')}
          </Button>
          <Button icon={<WalletOutlined />} disabled={!live} loading={busy === 'balance'} onClick={checkBalance}>
            {t('smsSet.balance')}
          </Button>
          {balance !== null && <Typography.Text strong>{balance}</Typography.Text>}
        </Space>
      </Form>
    </Card>
  )
}

function TemplateDrawer({ template, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const vars = template.vars ?? BULK_VARS
  return (
    <FormDrawer
      title={template.id ? `${t('common.edit')} — ${template.name}` : t('smsSet.addTemplate')}
      initialValues={template}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = template.id ? await api.put(`/studio/sms-templates/${template.id}`, values) : await api.post('/studio/sms-templates', values)
        queryClient.invalidateQueries({ queryKey: ['studio'] })
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="body" label={t('sms.message')} rules={[{ required: true, whitespace: true, message: t('sms.bodyRequired') }]}>
        <SmsComposer vars={vars} rows={6} />
      </Form.Item>
      {template.key === 'otp' && <Alert type="warning" showIcon title={t('smsSet.otpHelp')} />}
    </FormDrawer>
  )
}

// অটো SMS (বিল, পেমেন্ট, মেয়াদ, বন্ধ/চালু, টিকেট, OTP) ও নিজের বাল্ক টেমপ্লেট
function TemplatesCard() {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const [editing, setEditing] = useState(null)
  const { data } = useQuery({
    queryKey: ['studio', 'sms-templates'],
    queryFn: async () => (await api.get('/studio/sms/templates')).data.data,
  })

  return (
    <Card
      title={t('smsSet.templates')}
      extra={
        <Button icon={<PlusOutlined />} onClick={() => setEditing({ vars: BULK_VARS })}>
          {t('smsSet.addTemplate')}
        </Button>
      }
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('smsSet.templatesHelp')}
      </Typography.Paragraph>
      <Table
        rowKey="id"
        size="small"
        loading={!data}
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={data}
        columns={[
          {
            title: t('common.name'),
            dataIndex: 'name',
            render: (name, tpl) => (
              <>
                <strong>{tpl.key ? t(`sms.templates.${tpl.key}`, name) : name}</strong>
                <div>
                  <Tag style={{ marginTop: 4 }}>{tpl.key ? t('smsSet.auto') : t('smsSet.custom')}</Tag>
                </div>
              </>
            ),
          },
          {
            title: t('sms.message'),
            dataIndex: 'body',
            render: (body) => (
              <div style={{ maxWidth: 440, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
                {body}
                <div style={{ fontSize: 12, color: '#607D8B' }}>{t('sms.partsN', { n: smsInfo(body).parts })}</div>
              </div>
            ),
          },
          {
            title: t('smsSet.on'),
            dataIndex: 'is_active',
            render: (on, tpl) => (
              <Switch
                checked={on}
                disabled={tpl.key === 'otp'}
                onChange={(v) => run(() => api.put(`/studio/sms-templates/${tpl.id}`, { is_active: v }))}
              />
            ),
          },
          {
            title: t('common.actions'),
            key: 'actions',
            render: (_, tpl) => (
              <Space>
                <Button size="small" icon={<EditOutlined />} onClick={() => setEditing(tpl)} aria-label={t('common.edit')} />
                {!tpl.key && (
                  <Button
                    size="small"
                    danger
                    icon={<DeleteOutlined />}
                    aria-label={t('common.delete')}
                    onClick={() =>
                      confirm({ title: t('smsSet.deleteTemplate', { name: tpl.name }), content: t('trash.note'), request: () => api.delete(`/studio/sms-templates/${tpl.id}`) })
                    }
                  />
                )}
              </Space>
            ),
          },
        ]}
      />
      {editing && <TemplateDrawer template={editing} onClose={() => setEditing(null)} />}
    </Card>
  )
}

// Studio → সেটিংস → SMS
export default function SmsSettings() {
  const { t } = useTranslation()
  const { data, error, refetch } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get('/studio/sms-settings')).data.data })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
  if (!data) return <Skeleton active />

  return (
    <>
      <PageHeader title={t('menu.smsSettings')} />
      <Row gutter={[16, 16]}>
        <Col xs={24} lg={12}>
          <ProviderCard key={JSON.stringify(data.settings)} data={data} />
        </Col>
        <Col xs={24} lg={12}>
          <TestCard live={data.live} />
          {data.dlr_url && (
            <Card title={t('sms.dlrUrl')} style={{ marginBottom: 16 }}>
              <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
                {t('sms.dlrUrlHelp')}
              </Typography.Paragraph>
              <Typography.Paragraph style={{ marginBottom: 0 }}>
                <Typography.Text code copyable>
                  {data.dlr_url}
                </Typography.Text>
              </Typography.Paragraph>
            </Card>
          )}
          <Alert type="info" showIcon title={t('smsSet.autoHelp')} />
        </Col>
        <Col span={24}>
          <TemplatesCard />
        </Col>
      </Row>
    </>
  )
}
