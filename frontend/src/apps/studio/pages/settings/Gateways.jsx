import { useState } from 'react'
import { Alert, App, Button, Card, Col, Form, Input, InputNumber, Modal, Result, Row, Skeleton, Space, Switch, Table, Tag, Tooltip, Typography } from 'antd'
import { ApiOutlined, DeleteOutlined, KeyOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { appBase } from '@/components/payment/payApi'
import { useAction } from '@/hooks/useAction'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'payment-settings']
const SECRETS = ['bkash_password', 'bkash_app_secret', 'nagad_private_key', 'sslcommerz_store_password']

// গোপন ঘর: আগে দেওয়া থাকলে "দেওয়া আছে" — খালি রাখলে আগেরটাই থাকে
function SecretInput({ saved, textarea, ...props }) {
  const { t } = useTranslation()
  const placeholder = saved ? t('gateway.secretSaved') : ''
  return textarea ? (
    <Input.TextArea rows={3} placeholder={placeholder} autoComplete="off" spellCheck={false} {...props} />
  ) : (
    <Input.Password placeholder={placeholder} autoComplete="new-password" {...props} />
  )
}

function GatewayCard({ name, data, children, extra }) {
  const { t } = useTranslation()
  const enabled = data.settings[`${name}_enabled`]
  const configured = data.configured[name]
  return (
    <Card
      title={t(`pay.gateways.${name}`)}
      style={{ marginBottom: 16 }}
      extra={
        <Space size={4}>
          {enabled ? <Tag color="success">{t('gateway.on')}</Tag> : <Tag>{t('gateway.off')}</Tag>}
          {!configured && <Tag color="warning">{t('gateway.incomplete')}</Tag>}
          {enabled && data.settings[`${name}_sandbox`] && <Tag color="gold">{t('pay.sandbox')}</Tag>}
        </Space>
      }
    >
      <Row gutter={16}>
        <Col xs={12}>
          <Form.Item name={`${name}_enabled`} label={t('gateway.enabled')} valuePropName="checked">
            <Switch />
          </Form.Item>
        </Col>
        <Col xs={12}>
          <Form.Item name={`${name}_sandbox`} label={t('gateway.sandbox')} valuePropName="checked" extra={t('gateway.sandboxHelp')}>
            <Switch />
          </Form.Item>
        </Col>
      </Row>
      {children}
      {extra}
    </Card>
  )
}

function SettingsForm({ data }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const saved = data.secrets

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.put('/studio/payment-settings', values)
      message.success(res.data.message)
      form.resetFields(SECRETS)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
      queryClient.invalidateQueries({ queryKey: KEY })
      queryClient.invalidateQueries({ queryKey: ['public', 'pay-options'] })
    }
  }

  async function testBkash() {
    setTesting(true)
    try {
      message.success((await api.post('/studio/payment-settings/test/bkash')).data.message)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setTesting(false)
    }
  }

  return (
    <Form form={form} layout="vertical" initialValues={data.settings} onFinish={save} autoComplete="off">
      <Card title={t('gateway.general')} style={{ marginBottom: 16 }}>
        <Row gutter={16}>
          <Col xs={12} md={8}>
            <Form.Item name="min_amount" label={t('gateway.minAmount')}>
              <InputNumber min={1} max={1000} precision={0} prefix="৳" style={{ width: '100%' }} />
            </Form.Item>
          </Col>
          <Col xs={12} md={8}>
            <Form.Item name="max_amount" label={t('gateway.maxAmount')}>
              <InputNumber min={100} max={500000} precision={0} prefix="৳" style={{ width: '100%' }} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="inbox_auto_approve" label={t('gateway.autoApprove')} valuePropName="checked" extra={t('gateway.autoApproveHelp')} style={{ marginBottom: 0 }}>
          <Switch />
        </Form.Item>
      </Card>

      <GatewayCard
        name="bkash"
        data={data}
        extra={
          <Button icon={<ApiOutlined />} loading={testing} disabled={!data.configured.bkash} onClick={testBkash}>
            {t('gateway.testConnection')}
          </Button>
        }
      >
        <Typography.Paragraph type="secondary">{t('gateway.bkashHelp')}</Typography.Paragraph>
        <Row gutter={16}>
          <Col xs={24} md={12}>
            <Form.Item name="bkash_username" label={t('gateway.username')}>
              <Input maxLength={200} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="bkash_password" label={t('gateway.password')}>
              <SecretInput saved={saved.bkash_password} maxLength={200} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="bkash_app_key" label={term('App key')}>
              <Input maxLength={200} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="bkash_app_secret" label={term('App secret')}>
              <SecretInput saved={saved.bkash_app_secret} maxLength={200} />
            </Form.Item>
          </Col>
        </Row>
      </GatewayCard>

      <GatewayCard name="nagad" data={data}>
        <Typography.Paragraph type="secondary">{t('gateway.nagadHelp')}</Typography.Paragraph>
        <Row gutter={16}>
          <Col xs={24} md={12}>
            <Form.Item name="nagad_merchant_id" label={term('Merchant ID')}>
              <Input maxLength={50} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="nagad_merchant_number" label={t('gateway.merchantNumber')}>
              <Input maxLength={20} placeholder={term('01XXXXXXXXX')} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="nagad_public_key" label={t('gateway.nagadPublicKey')}>
          <Input.TextArea rows={3} maxLength={5000} spellCheck={false} />
        </Form.Item>
        <Form.Item name="nagad_private_key" label={t('gateway.merchantPrivateKey')}>
          <SecretInput saved={saved.nagad_private_key} textarea maxLength={5000} />
        </Form.Item>
      </GatewayCard>

      <GatewayCard name="sslcommerz" data={data}>
        <Typography.Paragraph type="secondary">{t('gateway.sslHelp')}</Typography.Paragraph>
        <Row gutter={16}>
          <Col xs={24} md={12}>
            <Form.Item name="sslcommerz_store_id" label={term('Store ID')}>
              <Input maxLength={200} />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Form.Item name="sslcommerz_store_password" label={t('gateway.storePassword')}>
              <SecretInput saved={saved.sslcommerz_store_password} maxLength={200} />
            </Form.Item>
          </Col>
        </Row>
        <Typography.Text type="secondary">
          {term('IPN URL')}: <Typography.Text className="latin" copyable>{data.urls.ipn}</Typography.Text>
        </Typography.Text>
      </GatewayCard>

      <Button type="primary" htmlType="submit" size="large" loading={saving} style={{ marginBottom: 24 }}>
        {t('common.save')}
      </Button>
    </Form>
  )
}

// টোকেন একবারই দেখানো হয় — সাথে forwarder অ্যাপে কী বসাতে হবে
function TokenModal({ token, url, onClose }) {
  const { t } = useTranslation()
  return (
    <Modal open title={t('mfs.tokenTitle')} onCancel={onClose} onOk={onClose} okText={t('mfs.tokenDone')} cancelButtonProps={{ style: { display: 'none' } }} mask={{ closable: false }}>
      <Alert type="warning" showIcon title={t('mfs.tokenOnce')} style={{ marginBottom: 12 }} />
      <Typography.Paragraph>
        Token: <Typography.Text code copyable>{token}</Typography.Text>
      </Typography.Paragraph>
      <Typography.Paragraph>
        URL: <Typography.Text code copyable>{url}</Typography.Text>
      </Typography.Paragraph>
      <SetupSteps url={url} />
    </Modal>
  )
}

function SetupSteps({ url }) {
  const { t } = useTranslation()
  return (
    <ol style={{ paddingLeft: 20, margin: 0, lineHeight: 1.8 }}>
      <li>{t('mfs.step1')}</li>
      <li>
        {t('mfs.step2')} <Typography.Text code>{url}</Typography.Text>
      </li>
      <li>
        {t('mfs.step3')} <Typography.Text code>X-Device-Token</Typography.Text>
      </li>
      <li>
        {t('mfs.step4')} <Typography.Text code>{'{"from": "<sender>", "text": "<message>", "receivedStamp": "<timestamp>"}'}</Typography.Text>
      </li>
      <li>{t('mfs.step5')}</li>
      <li>{t('mfs.step6')}</li>
    </ol>
  )
}

function DevicesCard() {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const [adding, setAdding] = useState(false)
  const [token, setToken] = useState(null)
  const { data } = useQuery({
    queryKey: ['studio', 'mfs-devices'],
    queryFn: async () => (await api.get('/studio/mfs/devices', { params: { base: appBase() } })).data.data,
  })

  return (
    <Card
      title={t('mfs.devicesTitle')}
      extra={
        <Button icon={<PlusOutlined />} onClick={() => setAdding(true)}>
          {t('mfs.addDevice')}
        </Button>
      }
      style={{ marginBottom: 16 }}
    >
      <Typography.Paragraph type="secondary">{t('mfs.devicesHelp')}</Typography.Paragraph>
      <Table
        rowKey="id"
        size="small"
        loading={!data}
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={data?.devices}
        locale={{ emptyText: t('mfs.noDevice') }}
        columns={[
          // নাম, নম্বর, টোকেনের শেষ অংশ ও শেষ SMS এক ঘরে — পাশের সরু কলামে যেন আঁটে
          {
            title: t('common.name'),
            dataIndex: 'name',
            render: (v, d) => (
              <>
                {v}
                <div style={{ fontSize: 12, color: '#607D8B' }}>
                  {[d.number, `${term('Token')} …${d.token_hint}`].filter(Boolean).join(' · ')}
                </div>
                <div style={{ fontSize: 12, color: '#607D8B' }}>
                  {t('mfs.lastSeen')}: {d.last_seen_at ? <DateText value={d.last_seen_at} /> : t('mfs.neverSeen')}
                </div>
              </>
            ),
          },
          {
            title: t('gateway.enabled'),
            dataIndex: 'is_active',
            width: 64,
            render: (v, d) => <Switch size="small" aria-label={t('gateway.enabled')} checked={v} onChange={(on) => run(() => api.put(`/studio/mfs/devices/${d.id}`, { name: d.name, number: d.number, is_active: on }))} />,
          },
          {
            title: '',
            key: 'actions',
            align: 'right',
            width: 80,
            render: (_, d) => (
              <Space size={4}>
                <Tooltip title={t('mfs.newToken')}>
                  <Button
                    size="small"
                    icon={<KeyOutlined />}
                    aria-label={t('mfs.newToken')}
                    onClick={() =>
                      confirm({
                        title: t('mfs.newToken'),
                        content: t('mfs.newTokenHelp'),
                        danger: false,
                        request: () => api.post(`/studio/mfs/devices/${d.id}/token`),
                        onDone: (res) => setToken(res.data.data.token),
                      })
                    }
                  />
                </Tooltip>
                <Button
                  size="small"
                  danger
                  type="text"
                  icon={<DeleteOutlined />}
                  aria-label={t('common.delete')}
                  onClick={() => confirm({ title: `${t('common.delete')} — ${d.name}`, content: t('mfs.deleteHelp'), request: () => api.delete(`/studio/mfs/devices/${d.id}`) })}
                />
              </Space>
            ),
          },
        ]}
      />
      {data && (
        <div style={{ marginTop: 16 }}>
          <Typography.Text strong>{t('mfs.setupTitle')}</Typography.Text>
          <SetupSteps url={data.url} />
        </div>
      )}
      {adding && (
        <FormDrawer
          title={t('mfs.addDevice')}
          onClose={() => setAdding(false)}
          onSubmit={async (values) => {
            const res = await api.post('/studio/mfs/devices', values)
            setToken(res.data.data.token)
            return res
          }}
        >
          <Form.Item name="name" label={t('mfs.deviceName')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
            <Input maxLength={100} placeholder={t('mfs.deviceNameHint')} />
          </Form.Item>
          <Form.Item name="number" label={t('mfs.deviceNumber')}>
            <Input maxLength={20} placeholder={term('01XXXXXXXXX')} />
          </Form.Item>
        </FormDrawer>
      )}
      {token && data && <TokenModal token={token} url={data.url} onClose={() => setToken(null)} />}
    </Card>
  )
}

// সেটিংস → পেমেন্ট গেটওয়ে: bKash, Nagad, SSLCommerz (গোপন ঘর এনক্রিপ্টেড), টাকার সীমা, পার্সোনাল ইনবক্সের ফোন
export default function Gateways() {
  const { t } = useTranslation()
  const { data, error } = useQuery({
    queryKey: KEY,
    queryFn: async () => (await api.get('/studio/payment-settings', { params: { base: appBase() } })).data.data,
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  return (
    <>
      <PageHeader title={t('menu.gateways')} />
      {data.test_gateway && <Alert type="warning" showIcon title={t('gateway.testGatewayOn')} style={{ marginBottom: 16 }} />}
      <Row gutter={16}>
        <Col xs={24} xl={14}>
          <SettingsForm data={data} />
        </Col>
        <Col xs={24} xl={10}>
          <DevicesCard />
          <Card title={t('gateway.urlsTitle')}>
            <Typography.Paragraph type="secondary">{t('gateway.urlsHelp')}</Typography.Paragraph>
            <Typography.Paragraph>
              {term('SSLCommerz IPN')}: <Typography.Text code copyable>{data.urls.ipn}</Typography.Text>
            </Typography.Paragraph>
            <Typography.Paragraph>
              {term('Callback')}: <Typography.Text code>{`${data.urls.callback}{bkash|nagad|sslcommerz}/{ref}`}</Typography.Text>
            </Typography.Paragraph>
            <Typography.Paragraph style={{ marginBottom: 0 }}>
              {t('mfs.devicesTitle')}: <Typography.Text code copyable>{data.urls.inbox}</Typography.Text>
            </Typography.Paragraph>
          </Card>
        </Col>
      </Row>
    </>
  )
}
