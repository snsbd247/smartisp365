import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Card, Col, Dropdown, Empty, Progress, Result, Row, Skeleton, Space, Tag, Typography } from 'antd'
import { MoreOutlined, ReloadOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import { useAction } from '@/hooks/useAction'
import { duration } from '@/utils/network'
import DeviceDrawer from './DeviceDrawer'
import { MacModal, PonModal, PortsDrawer, ProbeModal } from './DeviceTools'
import OnuCommandModal from './OnuCommandModal'

const URL = '/studio/network/devices'
const STATUS = { online: 'success', offline: 'error', unknown: 'default' }
const WINDOWS = { form: DeviceDrawer, ports: PortsDrawer, pons: PonModal, macs: MacModal, probe: ProbeModal, authorize: AuthorizeWindow }

// নতুন ONU বসানো (authorize): OLT এর কমান্ড লাইনে যায়
function AuthorizeWindow({ device, onClose }) {
  return <OnuCommandModal device={device} action="authorize" onClose={onClose} />
}

export default function DeviceList({ devices, error, kind, manage }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(null) // { type, device }
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!devices) return <Skeleton active />
  if (!devices.length) {
    return (
      <Card>
        <Empty description={t(kind === 'olt' ? 'olt.noOlt' : 'olt.noSwitch')} />
      </Card>
    )
  }
  const Window = WINDOWS[open?.type]
  return (
    <>
      <Row gutter={[16, 16]}>
        {devices.map((d) => (
          <Col key={d.id} xs={24} lg={12} xxl={8}>
            <DeviceCard device={d} manage={manage} onOpen={(type) => setOpen({ type, device: d })} />
          </Col>
        ))}
      </Row>
      {Window && <Window device={open.device} manage={manage} onClose={() => setOpen(null)} />}
    </>
  )
}

function DeviceCard({ device: d, manage, onOpen }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const olt = d.type === 'olt'
  const onus = (filter) => `/studio/network/olt?${new URLSearchParams({ tab: 'onus', device: d.id, ...filter })}`
  const rows = [
    ['net.address', `${d.host}:${d.snmp_port}`],
    ['olt.brand', olt ? d.profile_label : d.sys_descr],
    ['net.uptime', d.uptime_seconds !== null && duration(d.uptime_seconds, t)],
    ['olt.lastTrap', d.last_trap_at && <DateText value={d.last_trap_at} />],
    ['net.lastSeen', d.last_seen_at && <DateText key="d" value={d.last_seen_at} />],
    olt && ['olt.readAt', d.onu_at && <DateText key="o" value={d.onu_at} />],
  ].filter(Boolean)
  const items = [
    { key: 'macs', label: t('olt.macTable'), onClick: () => onOpen('macs') },
    { key: 'ping', label: t('olt.ping'), onClick: () => run(async () => {
      const res = await api.post(`${URL}/${d.id}/ping`)
      const { received, avg_ms: ms } = res.data.data
      if (!received) throw Object.assign(new Error(), { response: { data: { message: t('olt.pingNone') } } })
      return { data: { message: t('olt.pingOk', { n: received, ms }) } }
    }) },
    ...(manage
      ? [
          olt && { key: 'probe', label: t('olt.probe'), onClick: () => onOpen('probe') },
          { type: 'divider' },
          { key: 'edit', label: t('common.edit'), onClick: () => onOpen('form') },
{
            key: 'toggle',
            label: t(d.is_active ? 'common.disable' : 'common.enable'),
            onClick: () => {
              const request = () => api.put(`${URL}/${d.id}/status`, { active: !d.is_active })
              return d.is_active ? confirm({ title: t('common.disableAsk', { name: d.name }), content: t('net.activeHelp'), okText: t('common.disable'), request }) : run(request)
            },
          },
          {
            key: 'delete',
            label: t('common.delete'),
            danger: true,
            onClick: () => confirm({ title: t('net.deleteRouter', { name: d.name }), content: t(olt ? 'olt.deleteOltHelp' : 'olt.deleteSwitchHelp'), okText: t('common.delete'), request: () => api.delete(`${URL}/${d.id}`) }),
          },
        ]
      : []),
  ].filter(Boolean)
  return (
    <Card
      style={{ height: '100%' }}
      title={
        <Space wrap>
          {d.name}
          <Tag color={d.is_active ? STATUS[d.status] : 'default'}>{t(d.is_active ? `net.status.${d.status}` : 'status.inactive')}</Tag>
        </Space>
      }
      extra={
        <Dropdown menu={{ items }} trigger={['click']}>
          <Button type="text" icon={<MoreOutlined />} aria-label={t('cust.more')} />
        </Dropdown>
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
          <div style={{ fontSize: 28, fontWeight: 700, lineHeight: 1.1 }}>{olt ? d.onu_online : d.ports_up}</div>
          <Typography.Text type="secondary">{t(olt ? 'olt.onuOf' : 'olt.portsOf', { n: olt ? d.onu_total : d.ports })}</Typography.Text>
          {olt && d.onu_total > 0 && <Progress percent={Math.round((100 * d.onu_online) / d.onu_total)} size="small" status="normal" />}
        </Col>
      </Row>
      {d.last_error && d.is_active && <Alert type={d.status === 'offline' ? 'error' : 'warning'} showIcon style={{ marginTop: 12 }} title={d.last_error} />}
      {d.onu_error && d.is_active && !d.last_error && <Alert type="warning" showIcon style={{ marginTop: 12 }} title={d.onu_error} />}
      {(d.los > 0 || d.dying_gasp > 0 || d.bad > 0 || d.watched_down > 0) && (
        <Space wrap size={4} style={{ marginTop: 12 }}>
          {d.los > 0 && (
            <Link to={onus({ state: 'los' })}>
              <Tag color="error">{t('olt.losN', { n: d.los })}</Tag>
            </Link>
          )}
          {d.dying_gasp > 0 && (
            <Link to={onus({ state: 'dying_gasp' })}>
              <Tag color="warning">{t('olt.dyingN', { n: d.dying_gasp })}</Tag>
            </Link>
          )}
          {d.bad > 0 && (
            <Link to={onus({ level: 'bad' })}>
              <Tag color="error">{t('olt.badN', { n: d.bad })}</Tag>
            </Link>
          )}
          {d.watched_down > 0 && <Tag color="error">{t('olt.watchedDownN', { n: d.watched_down })}</Tag>}
        </Space>
      )}
      <Space wrap style={{ marginTop: 12, display: 'flex' }}>
        <Button size="small" icon={<ReloadOutlined />} disabled={!d.is_active} onClick={() => run(() => api.post(`${URL}/${d.id}/poll`))}>
          {t('net.checkNow')}
        </Button>
        {olt && (
          <>
            <Button size="small" onClick={() => onOpen('pons')}>
              {t('olt.ponPorts')}
            </Button>
            <Link to={onus({})}>
              <Button size="small">{t('olt.onuList')}</Button>
            </Link>
            {manage && d.can_command && (
              <Button size="small" onClick={() => onOpen('authorize')}>
                {t('olt.cmd.actions.authorize')}
              </Button>
            )}
          </>
        )}
        <Button size="small" onClick={() => onOpen('ports')}>
          {t('olt.ports')}
        </Button>
      </Space>
    </Card>
  )
}
