import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Alert, App, Button, Card, Checkbox, Col, DatePicker, Form, Input, InputNumber, Modal, Result, Row, Select, Skeleton, Space, Switch, Table, Tabs, Tag, Typography } from 'antd'
import { PlusOutlined, ReloadOutlined, SendOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import ListTable from '@/components/table/ListTable'
import { useAction } from '@/hooks/useAction'
import { actionsColumn } from '@/utils/actionsColumn'
import { withNulls } from '@/utils/form'
import { term } from '@/utils/bangla'

const API_KEY = ['studio', 'api-clients']
const MAIL_KEY = ['studio', 'mail']
const PORTS = { ssl: 465, tls: 587, none: 25 }

function TokenModal({ token, onClose }) {
  const { t } = useTranslation()
  return (
    <Modal open title={t('ext.tokenTitle')} onCancel={onClose} onOk={onClose} okText={t('mfs.tokenDone')} cancelButtonProps={{ style: { display: 'none' } }} mask={{ closable: false }}>
      <Alert type="warning" showIcon title={t('mfs.tokenOnce')} style={{ marginBottom: 12 }} />
      <Typography.Text code copyable style={{ wordBreak: 'break-all' }}>
        {token}
      </Typography.Text>
    </Modal>
  )
}

function ClientForm({ client, abilities, onClose, onToken }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t(client.id ? 'common.edit' : 'ext.add')}
      initialValues={{ is_active: true, abilities: [], ...client, allowed_ips: client.allowed_ips ?? [], expires_on: client.expires_on ? dayjs(client.expires_on) : null }}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = { ...withNulls(values), expires_on: values.expires_on?.format('YYYY-MM-DD') ?? null }
        const res = client.id ? await api.put(`/studio/api-clients/${client.id}`, body) : await api.post('/studio/api-clients', body)
        queryClient.invalidateQueries({ queryKey: API_KEY })
        if (res.data.data?.token) onToken(res.data.data.token)
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} extra={t('ext.nameHelp')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="abilities" label={t('ext.abilities')} rules={[{ required: true, message: t('login.required') }]}>
        <Checkbox.Group style={{ flexDirection: 'column', gap: 8 }} options={abilities.map((a) => ({ value: a, label: t(`ext.can.${a.replace('.', '_')}`) }))} />
      </Form.Item>
      <Form.Item name="allowed_ips" label={t('ext.ips')} extra={t('ext.ipsHelp')}>
        <Select mode="tags" open={false} suffix={null} tokenSeparators={[',', ' ']} placeholder="203.0.113.10" />
      </Form.Item>
      <Form.Item name="expires_on" label={t('ext.expires')} extra={t('ext.expiresHelp')}>
        <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} />
      </Form.Item>
      <Form.Item name="is_active" label={t('status.active')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}

function Tokens({ data }) {
  const { t } = useTranslation()
  const { confirm } = useAction()
  const [open, setOpen] = useState(null)
  const [token, setToken] = useState(null)
  return (
    <>
      <Typography.Paragraph type="secondary">{t('ext.help')}</Typography.Paragraph>
      <Button type="primary" icon={<PlusOutlined />} onClick={() => setOpen({})} style={{ marginBottom: 12 }}>
        {t('ext.add')}
      </Button>
      <Card styles={{ body: { padding: 16 } }}>
        <ListTable
          title={term('API')}
          name="api-clients"
          rowKey="id"
          size="middle"
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={data.clients}
          columns={[
            {
              title: t('common.name'),
              dataIndex: 'name',
              render: (v, c) => (
                <>
                  <strong>{v}</strong>
                  <div style={{ opacity: 0.65 }}>isp_…{c.token_hint}</div>
                </>
              ),
            },
            { title: t('ext.abilities'), dataIndex: 'abilities', render: (list) => <div style={{ maxWidth: 320 }}>{list.map((a) => <Tag key={a} style={{ marginBottom: 4 }}>{t(`ext.can.${a.replace('.', '_')}`)}</Tag>)}</div> },
            { title: term('IP'), dataIndex: 'allowed_ips', render: (v) => (v?.length ? v.join(', ') : t('ext.anyIp')) },
            { title: t('ext.expires'), dataIndex: 'expires_on', render: (v) => (v ? <DateText value={v} withTime={false} /> : t('ext.never')) },
            { title: t('ext.lastUsed'), dataIndex: 'last_used_at', render: (v, c) => (v ? <><DateText value={v} /><div style={{ opacity: 0.65 }}>{c.last_used_ip}</div></> : '—') },
            { title: t('common.status'), dataIndex: 'usable', render: (v) => <Tag color={v ? 'success' : 'default'}>{t(v ? 'status.active' : 'status.inactive')}</Tag> },
            actionsColumn(t, (c) => (
              <RowActions
                onEdit={() => setOpen(c)}
                toggle={{ active: c.is_active, name: c.name, url: `/studio/toggle/api-clients/${c.id}`, help: t('ext.disableHelp') }}
                remove={{ title: t('ext.deleteTitle'), content: c.name, url: `/studio/api-clients/${c.id}`, forever: true }}
                more={[
                  {
                    key: 'rotate',
                    icon: <ReloadOutlined />,
                    label: t('ext.rotate'),
                    onClick: () => confirm({ title: t('ext.rotateTitle'), content: t('ext.rotateHelp'), request: () => api.post(`/studio/api-clients/${c.id}/rotate`), onDone: (res) => setToken(res.data.data.token) }),
                  },
                ]}
              />
            )),
          ]}
        />
      </Card>
      {open && <ClientForm client={open} abilities={data.abilities} onClose={() => setOpen(null)} onToken={setToken} />}
      {token && <TokenModal token={token} onClose={() => setToken(null)} />}
    </>
  )
}

function Docs({ data }) {
  const { t } = useTranslation()
  return (
    <Card>
      <Typography.Paragraph>
        {t('ext.base')}: <Typography.Text code copyable>{data.base_url}</Typography.Text>
      </Typography.Paragraph>
      <Typography.Paragraph>{t('ext.authHelp')}</Typography.Paragraph>
      <pre style={{ overflowX: 'auto', background: 'rgba(128,128,128,.12)', padding: 12, borderRadius: 6 }}>
        {`curl -H "Authorization: Bearer isp_…" -H "Accept: application/json" "${data.base_url}/customers?status=active"

{ "success": true, "data": [ … ], "message": "", "meta": { "page": 1, "per_page": 25, "total": 120 } }`}
      </pre>
      <Table
        rowKey={(e) => e.method + e.path}
        size="middle"
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={data.docs}
        columns={[
          { title: t('ext.address'), key: 'path', render: (_, e) => <><Tag color={e.method === 'GET' ? 'blue' : 'green'}>{e.method}</Tag><Typography.Text code>{e.path}</Typography.Text></> },
          { title: t('ext.what'), dataIndex: 'key', render: (k) => <div style={{ maxWidth: 380, whiteSpace: 'normal' }}>{t(`ext.docs.${k}`)}</div> },
          { title: t('ext.params'), dataIndex: 'params', render: (p) => (p.length ? p.join(', ') : '—') },
          { title: t('ext.abilities'), dataIndex: 'ability', render: (a) => (a ? t(`ext.can.${a.replace('.', '_')}`) : '—') },
        ]}
      />
      <Typography.Paragraph type="secondary" style={{ marginTop: 12, marginBottom: 0 }}>
        {t('ext.limits')}
      </Typography.Paragraph>
    </Card>
  )
}

function MailForm({ data }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { run } = useAction()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const [to, setTo] = useState(data.alert_to[0] ?? '')
  const [testing, setTesting] = useState(false)

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      message.success((await api.put('/studio/mail', withNulls(values))).data.message)
      form.resetFields(['password'])
      queryClient.invalidateQueries({ queryKey: MAIL_KEY })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card style={{ maxWidth: 760 }}>
      <Typography.Paragraph type="secondary">{t('mail.help')}</Typography.Paragraph>
      <Form form={form} layout="vertical" initialValues={data} onFinish={save} autoComplete="off">
        <Form.Item name="enabled" label={t('mail.enabled')} valuePropName="checked">
          <Switch />
        </Form.Item>
        <Row gutter={16}>
          <Col xs={24} md={12}>
            <Form.Item name="host" label={t('mail.host')}>
              <Input maxLength={200} placeholder="smtp.gmail.com" />
            </Form.Item>
          </Col>
          <Col xs={14} md={7}>
            <Form.Item name="encryption" label={t('mail.encryption')}>
              <Select onChange={(v) => form.setFieldValue('port', PORTS[v])} options={[{ value: 'ssl', label: term('SSL') }, { value: 'tls', label: term('TLS (STARTTLS)') }, { value: 'none', label: t('mail.none') }]} />
            </Form.Item>
          </Col>
          <Col xs={10} md={5}>
            <Form.Item name="port" label={t('mail.port')}>
              <InputNumber min={1} max={65535} precision={0} style={{ width: '100%' }} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="username" label={t('gateway.username')}>
              <Input maxLength={200} autoComplete="off" />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="password" label={t('gateway.password')} extra={t('mail.passwordHelp')}>
              <Input.Password autoComplete="new-password" placeholder={data.has_password ? t('gateway.secretSaved') : ''} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="from_address" label={t('mail.from')}>
              <Input maxLength={150} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="from_name" label={t('mail.fromName')}>
              <Input maxLength={100} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="alert_to" label={t('mail.alertTo')} extra={t('mail.alertToHelp')}>
          <Select mode="tags" open={false} suffix={null} tokenSeparators={[',', ' ']} />
        </Form.Item>
        <Button type="primary" htmlType="submit" loading={saving}>
          {t('common.save')}
        </Button>
      </Form>
      <Space.Compact style={{ marginTop: 24, width: '100%', maxWidth: 420 }}>
        <Input value={to} onChange={(e) => setTo(e.target.value)} placeholder={t('mail.testTo')} aria-label={t('mail.testTo')} />
        <Button
          icon={<SendOutlined />}
          loading={testing}
          disabled={!to}
          onClick={async () => {
            setTesting(true)
            await run(() => api.post('/studio/mail/test', { to }))
            setTesting(false)
          }}
        >
          {t('mail.test')}
        </Button>
      </Space.Compact>
    </Card>
  )
}

// Studio → সেটিংস → API ও ইমেইল
export default function Integrations() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const { data: clients, error } = useQuery({ queryKey: API_KEY, queryFn: async () => (await api.get('/studio/api-clients')).data.data })
  const { data: mail } = useQuery({ queryKey: MAIL_KEY, queryFn: async () => (await api.get('/studio/mail')).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return (
    <>
      <PageHeader title={t('menu.integrations')} />
      <Tabs
        activeKey={params.get('tab') || 'mail'}
        onChange={(tab) => setParams({ tab }, { replace: true })}
        items={[
          { key: 'mail', label: t('mail.title'), children: mail ? <MailForm data={mail} /> : <Skeleton active /> },
          { key: 'tokens', label: t('ext.tokens'), children: clients ? <Tokens data={clients} /> : <Skeleton active /> },
          { key: 'docs', label: t('ext.docsTitle'), children: clients ? <Docs data={clients} /> : <Skeleton active /> },
        ]}
      />
    </>
  )
}
