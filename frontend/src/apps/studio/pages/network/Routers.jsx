import { useState } from 'react'
import { Alert, Button, Card, Checkbox, Col, Dropdown, Empty, Form, Input, InputNumber, Modal, Progress, Result, Row, Select, Skeleton, Space, Switch, Tag, Typography } from 'antd'
import { ApiOutlined, AreaChartOutlined, CodeOutlined, LineChartOutlined, MoreOutlined, PlusOutlined, ReloadOutlined, SettingOutlined, WifiOutlined } from '@ant-design/icons'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import { appBase } from '@/components/payment/payApi'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import HotspotSetup from './HotspotSetup'
import InterfaceGraph from './InterfaceGraph'
import { LiveGraph } from './LiveGraph'
import { RouterSelect } from './shared'
import { term } from '@/utils/bangla'

const URL = '/studio/network/routers'
const STATUS = { online: 'success', offline: 'error', unknown: 'default' }

// Studio → নেটওয়ার্ক → MikroTik রাউটার
export default function Routers() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const manage = can('network.manage')
  const [open, setOpen] = useState(null) // { type, router }
  const { data, error } = useQuery({ queryKey: ['studio', 'routers'], queryFn: async () => (await api.get(URL)).data.data, refetchInterval: 30_000 })
  const close = () => setOpen(null)

  const add = manage && (
    <Button type="primary" icon={<PlusOutlined />} onClick={() => setOpen({ type: 'form', router: {} })}>
      {t('net.addRouter')}
    </Button>
  )
  return (
    <>
      <PageHeader
        title={t('menu.routers')}
        extra={
          <Space wrap>
            {manage && (
              <Button icon={<SettingOutlined />} onClick={() => setOpen({ type: 'settings' })}>
                {t('net.settings')}
              </Button>
            )}
            {data?.length > 0 && add}
          </Space>
        }
      />
      {error ? (
        <Result status="warning" title={apiErrorMessage(error)} />
      ) : !data ? (
        <Skeleton active />
      ) : data.length === 0 ? (
        <Card>
          <Empty description={t('net.noRouters')}>{add}</Empty>
        </Card>
      ) : (
        <Row gutter={[16, 16]}>
          {data.map((r) => (
            <Col key={r.id} xs={24} lg={12} xxl={8}>
              <RouterCard router={r} manage={manage} onOpen={(type) => setOpen({ type, router: r })} />
            </Col>
          ))}
        </Row>
      )}
      {open?.type === 'form' && <RouterDrawer router={open.router} onClose={close} />}
      {open?.type === 'mode' && <ModeModal router={open.router} onClose={close} />}
      {open?.type === 'traffic' && <TrafficModal router={open.router} onClose={close} />}
      {open?.type === 'graph' && <InterfaceGraph router={open.router} onClose={close} />}
      {open?.type === 'scripts' && <ScriptsModal router={open.router} onClose={close} />}
      {open?.type === 'hotspot' && <HotspotSetup router={open.router} onClose={close} />}
      {open?.type === 'settings' && <SettingsDrawer onClose={close} />}
    </>
  )
}

function RouterCard({ router: r, manage, onOpen }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const control = r.mode === 'control'
  const pull = r.link === 'pull' // সার্ভার ঢোকে না, রাউটার নিজে আসে
  const rows = [
    pull ? ['net.link', t('net.linkPullShort')] : ['net.address', `${r.host}:${r.api_port}${r.use_ssl ? ' (SSL)' : ''}`],
    ['net.model', [r.model, r.ros_version].filter(Boolean).join(' · ')],
    ['net.uptime', r.uptime],
    ['net.lastSeen', r.last_seen_at && <DateText key="d" value={r.last_seen_at} />],
  ]
  const items = [
    { key: 'edit', label: t('common.edit'), onClick: () => onOpen('form') },
{
            key: 'toggle',
            label: t(r.is_active ? 'common.disable' : 'common.enable'),
            onClick: () => {
              const request = () => api.put(`${URL}/${r.id}/status`, { active: !r.is_active })
              return r.is_active ? confirm({ title: t('common.disableAsk', { name: r.name }), content: t('net.activeHelp'), okText: t('common.disable'), request }) : run(request)
            },
          },
    { key: 'hotspot', icon: <WifiOutlined />, label: t('hsetup.title'), onClick: () => onOpen('hotspot') },
    !pull && { key: 'scripts', icon: <CodeOutlined />, label: t('net.scripts'), onClick: () => onOpen('scripts') },
    r.failed > 0 && control && { key: 'retry', label: t('net.retryFailed', { n: r.failed }), onClick: () => run(() => api.post(`${URL}/${r.id}/retry`)) },
    { type: 'divider' },
    {
      key: 'delete',
      label: t('common.delete'),
      danger: true,
      onClick: () => confirm({ title: t('net.deleteRouter', { name: r.name }), content: t('net.deleteRouterHelp'), okText: t('common.delete'), request: () => api.delete(`${URL}/${r.id}`) }),
    },
  ].filter(Boolean)
  return (
    <Card
      style={{ height: '100%' }}
      title={
        <Space wrap>
          {r.name}
          <Tag color={r.is_active ? STATUS[r.status] : 'default'}>{t(r.is_active ? `net.status.${r.status}` : 'status.inactive')}</Tag>
          <Tag color={control ? 'blue' : 'gold'}>{t(`net.mode.${r.mode}`)}</Tag>
          {r.auth === 'radius' && <Tag color="purple">{term('RADIUS')}</Tag>}
        </Space>
      }
      extra={
        manage && (
          <Dropdown menu={{ items }} trigger={['click']}>
            <Button type="text" icon={<MoreOutlined />} aria-label={t('cust.more')} />
          </Dropdown>
        )
      }
    >
      <Row gutter={16}>
        <Col span={14}>
          {rows.map(([label, value]) => (
            <div key={label} style={{ marginBottom: 4, wordBreak: 'break-word' }}>
              <Typography.Text type="secondary">{t(label)}:</Typography.Text> {value || '—'}
            </div>
          ))}
        </Col>
        <Col span={10}>
          <div style={{ fontSize: 28, fontWeight: 700, lineHeight: 1.1 }}>{r.online_count}</div>
          <Typography.Text type="secondary">{t('net.onlineOf', { n: r.services })}</Typography.Text>
          {r.cpu_load !== null && (
            <div style={{ marginTop: 8, fontSize: 12 }}>
              {term('CPU')} <Progress percent={r.cpu_load} size="small" status={r.cpu_load >= 85 ? 'exception' : 'normal'} />
              {t('net.memory')} <Progress percent={r.memory_percent ?? 0} size="small" status={r.memory_percent >= 90 ? 'exception' : 'normal'} />
            </div>
          )}
        </Col>
      </Row>
      {r.last_error && r.is_active && <Alert type={r.status === 'offline' ? 'error' : 'warning'} showIcon style={{ marginTop: 12 }} title={r.last_error} />}
      {(r.pending > 0 || r.failed > 0) && (
        <Typography.Paragraph style={{ margin: '12px 0 0' }}>
          {r.pending > 0 && <Tag color="processing">{t('net.pendingN', { n: r.pending })}</Tag>}
          {r.failed > 0 && (
            <Link to={`/studio/network/services?tab=sync&router=${r.id}`}>
              <Tag color="error">{t('net.failedN', { n: r.failed })}</Tag>
            </Link>
          )}
        </Typography.Paragraph>
      )}
      {pull && manage && !r.last_seen_at && (
        <Alert
          type="info"
          showIcon
          style={{ marginTop: 12 }}
          title={t('net.pullWaiting')}
          action={
            <Button size="small" type="primary" onClick={() => onOpen('hotspot')}>
              {t('hsetup.title')}
            </Button>
          }
        />
      )}
      {(!pull || r.last_seen_at) && (
      <Space wrap style={{ marginTop: 12 }}>
        {!pull && (
          <Button size="small" icon={<ReloadOutlined />} disabled={!r.is_active} onClick={() => run(() => api.post(`${URL}/${r.id}/poll`))}>
            {t('net.checkNow')}
          </Button>
        )}
        {!pull && (
          <Button size="small" icon={<LineChartOutlined />} disabled={!r.is_active} onClick={() => onOpen('traffic')}>
            {t('net.live')}
          </Button>
        )}
        {/* রাউটার নিজে কাউন্টার পাঠায়, তাই pull এও গ্রাফ দেখা যায় */}
        <Button size="small" icon={<AreaChartOutlined />} onClick={() => onOpen('graph')}>
          {t('net.graph.title')}
        </Button>
        {!pull && (
          <Link to={`/studio/network/services?tab=audit&router=${r.id}`}>
            <Button size="small">{t('net.audit')}</Button>
          </Link>
        )}
        {!pull && manage && (
          <Button size="small" type={control ? 'default' : 'primary'} disabled={!r.is_active} onClick={() => onOpen('mode')}>
            {t(control ? 'net.toMonitor' : 'net.toControl')}
          </Button>
        )}
      </Space>
      )}
    </Card>
  )
}

function RouterDrawer({ router, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  const { data: settings } = useQuery({ queryKey: ['studio', 'network-settings'], queryFn: async () => (await api.get('/studio/network/settings')).data.data })
  const isNew = !router.id
  const noRadius = settings?.radius_installed === false && router.auth !== 'radius'
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  const [link, setLink] = useState(router.link ?? 'api')
  const pull = link === 'pull'
  return (
    <FormDrawer
      size={520}
      title={isNew ? t('net.addRouter') : `${t('common.edit')} — ${router.name}`}
      initialValues={isNew ? { link: 'api', api_port: 8728, use_ssl: false, auth: 'local', ppp_base_profile: 'default', username: 'smartisp' } : router}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = withNulls(values)
        const res = isNew ? await api.post(URL, body) : await api.put(`${URL}/${router.id}`, body)
        queryClient.invalidateQueries()
        return res
      }}
    >
      {isNew && !pull && <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('net.safeStart')} />}
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} placeholder={term('Core Router')} />
      </Form.Item>
      <Form.Item name="link" label={t('net.link')} extra={t(`net.linkHelp.${link}`)}>
        <Select onChange={setLink} options={['api', 'pull'].map((value) => ({ value, label: t(`net.links.${value}`) }))} />
      </Form.Item>
      {!pull && (
      <>
      <Row gutter={12}>
        <Col span={15}>
          <Form.Item name="host" label={t('net.host')} rules={required}>
            <Input maxLength={100} placeholder="10.0.0.1" autoComplete="off" />
          </Form.Item>
        </Col>
        <Col span={9}>
          <Form.Item name="api_port" label={t('net.apiPort')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={1} max={65535} precision={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="use_ssl" label={t('net.useSsl')} valuePropName="checked" extra={t('net.useSslHelp')}>
        <Switch />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="username" label={t('net.apiUser')} rules={required}>
            <Input maxLength={100} autoComplete="off" />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="password" label={t('login.password')} extra={!isNew && router.link !== 'pull' && t('cust.keepPassword')} rules={isNew || router.link === 'pull' ? [{ required: true, message: t('login.required') }] : []}>
            <Input.Password maxLength={200} autoComplete="new-password" />
          </Form.Item>
        </Col>
      </Row>
      <TestButton id={router.id} />
      </>
      )}
      {options?.all_branches && options.branches.length > 1 && (
        <Form.Item name="branch_id" label={t('locations.branch')}>
          <Select allowClear placeholder={t('net.allBranches')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
        </Form.Item>
      )}
      {!pull && (
      <>
      <Form.Item name="auth" label={t('net.auth')} rules={[{ required: true, message: t('login.required') }]} extra={noRadius && t('net.authNoServer')}>
        <Select options={['local', 'radius'].map((value) => ({ value, label: t(`net.auths.${value}`), disabled: value === 'radius' && noRadius }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={['auth']}>
        {({ getFieldValue }) => (getFieldValue('auth') ?? 'local') !== (router.auth ?? 'local') && <Alert type="warning" showIcon style={{ marginBottom: 24 }} title={t(`net.authSwitch.${getFieldValue('auth')}`)} />}
      </Form.Item>
      <Form.Item name="ppp_base_profile" label={t('net.baseProfile')} extra={t('net.baseProfileHelp')}>
        <Input maxLength={100} />
      </Form.Item>
      </>
      )}
      <Row gutter={12}>
        <Col span={pull ? 24 : 12}>
          <Form.Item name="hotspot_server" label={t('net.hotspotServer')}>
            <Input maxLength={100} placeholder={t('net.allServers')} />
          </Form.Item>
        </Col>
        {!pull && (
        <Col span={12}>
          <Form.Item name="dhcp_server" label={t('net.dhcpServer')}>
            <Input maxLength={100} placeholder={t('net.allServers')} />
          </Form.Item>
        </Col>
        )}
      </Row>
      {!pull && (
      <Form.Item name="lan_interface" label={t('net.lanInterface')} extra={t('net.lanInterfaceHelp')}>
        <Input maxLength={100} placeholder="bridge1" />
      </Form.Item>
      )}
      <Form.Item name="notes" label={t('cust.notes')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      {!isNew && (
        <Form.Item name="is_active" label={t('status.active')} valuePropName="checked" extra={t('net.activeHelp')}>
          <Switch />
        </Form.Item>
      )}
    </FormDrawer>
  )
}

// সংরক্ষণের আগেই ফর্মের তথ্য দিয়ে সংযোগ পরীক্ষা
function TestButton({ id }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(null)
  async function test() {
    clearFormErrors(form)
    setBusy(true)
    setResult(null)
    try {
      const { data } = (await api.post(`${URL}/test`, { ...withNulls(form.getFieldsValue()), name: form.getFieldValue('name') || 'test', id })).data
      setResult({ type: 'success', title: t('net.testOk', { name: data.identity }), text: [data.model, data.version, t('net.testCounts', { n: data.secrets, online: data.online }), `${t('net.profiles')}: ${data.profiles.join(', ')}`] })
    } catch (e) {
      form.setFields(formErrors(e))
      setResult({ type: 'error', title: apiErrorMessage(e), text: [] })
    } finally {
      setBusy(false)
    }
  }
  return (
    <div style={{ marginBottom: 24 }}>
      <Button icon={<ApiOutlined />} loading={busy} onClick={test}>
        {t('net.test')}
      </Button>
      {result && <Alert style={{ marginTop: 12 }} type={result.type} showIcon title={result.title} description={result.text.filter(Boolean).map((line) => <div key={line}>{line}</div>)} />}
    </div>
  )
}

function ModeModal({ router, onClose }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [all, setAll] = useState(false)
  const [busy, setBusy] = useState(false)
  const next = router.mode === 'control' ? 'monitor' : 'control'
  async function save() {
    setBusy(true)
    const res = await run(() => api.put(`${URL}/${router.id}/mode`, { mode: next, sync_all: all }))
    setBusy(false)
    if (res) onClose()
  }
  return (
    <Modal open title={`${t(next === 'control' ? 'net.toControl' : 'net.toMonitor')} — ${router.name}`} onCancel={onClose} onOk={save} confirmLoading={busy} okText={t('common.yes')} cancelText={t('common.cancel')}>
      <Typography.Paragraph>{t(`net.modeHelp.${next}`)}</Typography.Paragraph>
      {next === 'control' && (
        <>
          <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={t('net.auditFirst')} />
          <Checkbox checked={all} onChange={(e) => setAll(e.target.checked)}>
            {t('net.syncAll', { n: router.services })}
          </Checkbox>
        </>
      )}
    </Modal>
  )
}

function TrafficModal({ router, onClose }) {
  const { t } = useTranslation()
  const [name, setName] = useState(null)
  const { data, error } = useQuery({
    queryKey: ['studio', 'router-interfaces', router.id],
    queryFn: async () => (await api.get(`${URL}/${router.id}/interfaces`)).data.data,
    retry: false,
  })
  const current = name ?? data?.find((i) => i.running)?.name ?? data?.[0]?.name
  return (
    <Modal open width={680} title={`${t('net.live')} — ${router.name}`} onCancel={onClose} footer={null}>
      {error ? (
        <Alert type="error" showIcon title={apiErrorMessage(error)} />
      ) : (
        <>
          <Select
            loading={!data}
            value={current}
            onChange={setName}
            showSearch
            style={{ width: '100%', marginBottom: 16 }}
            options={(data ?? []).map((i) => ({ value: i.name, label: `${i.name}${i.running ? '' : ` (${t('net.notRunning')})`}` }))}
          />
          {current && <LiveGraph key={current} url={`${URL}/${router.id}/traffic`} params={{ interface: current }} toPoint={(d) => ({ down: d.rx, up: d.tx })} names={{ down: t('net.rx'), up: t('net.tx') }} />}
        </>
      )}
    </Modal>
  )
}

function ScriptsModal({ router, onClose }) {
  const { t } = useTranslation()
  const { data, error } = useQuery({
    queryKey: ['studio', 'router-scripts', router.id],
    queryFn: async () => (await api.get(`${URL}/${router.id}/scripts`, { params: { base: appBase() } })).data.data,
  })
  return (
    <Modal open width={820} title={`${t('net.scripts')} — ${router.name}`} onCancel={onClose} footer={null}>
      <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('net.scriptsHelp')} />
      {error && <Alert type="error" showIcon title={apiErrorMessage(error)} />}
      {!data && !error && <Skeleton active />}
      {data?.map((s) => (
        <div key={s.key} style={{ marginBottom: 20 }}>
          <Typography.Text strong>{t(`net.script.${s.key}`)}</Typography.Text>
          <Typography.Paragraph type="secondary" style={{ margin: '2px 0 6px' }}>
            {t(`net.script.${s.key}Help`)}
          </Typography.Paragraph>
          <Typography.Paragraph copyable={{ text: s.text }} style={{ margin: 0 }}>
            <pre style={{ margin: 0, maxHeight: 220, overflow: 'auto', fontSize: 12 }}>{s.text}</pre>
          </Typography.Paragraph>
        </div>
      ))}
    </Modal>
  )
}

function SettingsDrawer({ onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ['studio', 'network-settings'], queryFn: async () => (await api.get('/studio/network/settings')).data.data })
  if (!data) return null
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={t('net.settings')}
      size={520}
      initialValues={{ ...data, default_router_id: data.default_router_id ?? undefined, voucher_router_id: data.voucher_router_id ?? undefined }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put('/studio/network/settings', withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="suspend_mode" label={t('net.suspendMode')} rules={required}>
        <Select options={['disable', 'redirect'].map((value) => ({ value, label: t(`net.suspendModes.${value}`) }))} />
      </Form.Item>
      <Form.Item noStyle dependencies={['suspend_mode']}>
        {({ getFieldValue }) => <Typography.Paragraph type="secondary">{t(`net.suspendHelp.${getFieldValue('suspend_mode') || 'disable'}`)}</Typography.Paragraph>}
      </Form.Item>
      <Form.Item name="mac_lock" label={t('net.macLock')} valuePropName="checked" extra={t('net.macLockHelp')}>
        <Switch />
      </Form.Item>
      <Form.Item name="arp_lock" label={t('net.arpLock')} valuePropName="checked" extra={t('net.arpLockHelp')}>
        <Switch />
      </Form.Item>
      <Form.Item name="default_router_id" label={t('net.defaultRouter')} extra={t('net.defaultRouterHelp')}>
        <RouterSelect placeholder={t('net.noDefault')} style={{ width: '100%' }} />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="poll_minutes" label={t('net.pollMinutes')} rules={required}>
            <InputNumber min={1} max={15} precision={0} suffix={t('net.unitMinute')} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="usage_minutes" label={t('net.usageMinutes')} rules={required}>
            <InputNumber min={1} max={60} precision={0} suffix={t('net.unitMinute')} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="server_address" label={t('net.serverAddress')} extra={t('net.serverAddressHelp')}>
        <Input maxLength={100} placeholder="103.154.48.25" />
      </Form.Item>
      <Form.Item name="voucher_online" label={t('net.voucherOnline')} valuePropName="checked" extra={t('net.voucherOnlineHelp')}>
        <Switch />
      </Form.Item>
      <Form.Item name="voucher_router_id" label={t('net.voucherRouter')}>
        <RouterSelect placeholder={t('net.pickRouter')} style={{ width: '100%' }} />
      </Form.Item>
    </FormDrawer>
  )
}
