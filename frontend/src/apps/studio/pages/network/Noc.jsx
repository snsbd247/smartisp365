import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Badge, Button, Card, Col, ConfigProvider, Empty, Result, Row, Skeleton, Space, Tag, Typography, theme } from 'antd'
import { ApiOutlined, CloseCircleFilled, ClusterOutlined, CustomerServiceOutlined, DisconnectOutlined, FullscreenExitOutlined, FullscreenOutlined, ToolOutlined, WarningFilled, WarningOutlined, WifiOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import LineChart from '@/components/LineChart'
import PageHeader from '@/components/PageHeader'
import Tiles from '@/components/Tiles'
import { DOWN, UP, bps, duration } from '@/utils/network'
import { term } from '@/utils/bangla'

const REFRESH = 15_000
const STATE = { online: 'success', offline: 'error', unknown: 'default' }

// Studio → নেটওয়ার্ক → মনিটরিং। "বড় পর্দা" = দেয়ালের টিভির জন্য কালো, পুরো স্ক্রিন; নিজে নিজে আপডেট হয়।
export default function Noc() {
  const { t } = useTranslation()
  const wall = useRef(null)
  const [full, setFull] = useState(false)
  const { data, error, dataUpdatedAt, isError } = useQuery({
    queryKey: ['studio', 'noc'],
    queryFn: async () => (await api.get('/studio/noc')).data.data,
    refetchInterval: REFRESH,
    refetchIntervalInBackground: true,
  })

  useEffect(() => {
    const onChange = () => setFull(!!document.fullscreenElement)
    document.addEventListener('fullscreenchange', onChange)
    return () => document.removeEventListener('fullscreenchange', onChange)
  }, [])

  if (error && !data) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const button = full ? (
    <Button icon={<FullscreenExitOutlined />} onClick={() => document.exitFullscreen()}>
      {t('noc.exitWall')}
    </Button>
  ) : (
    <Button type="primary" icon={<FullscreenOutlined />} onClick={() => wall.current?.requestFullscreen?.()}>
      {t('noc.wall')}
    </Button>
  )
  const updated = (
    <Typography.Text type={isError ? 'danger' : 'secondary'}>
      {isError ? `${t('noc.stale')} · ` : ''}
      {t('noc.updated', { at: dayjs(dataUpdatedAt).format('hh:mm:ss A') })}
    </Typography.Text>
  )

  return (
    <>
      <PageHeader title={t('menu.monitoring')} extra={<Space wrap>{updated}{button}</Space>} />
      <div ref={wall} style={full ? { background: '#0B1220', padding: 20, height: '100vh', overflow: 'auto' } : undefined}>
        <ConfigProvider theme={full ? { algorithm: theme.darkAlgorithm, token: { colorBgContainer: '#131C2E', fontSize: 16 } } : undefined}>
          {full && (
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 }}>
              <Typography.Title level={3} style={{ margin: 0 }}>
                {t('menu.monitoring')}
              </Typography.Title>
              <Space>{updated}{button}</Space>
            </div>
          )}
          <Board data={data} />
        </ConfigProvider>
      </div>
    </>
  )
}

function Board({ data }) {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  const { customers, onu, tickets, field, server, backup, logs } = data
  const bad = token.colorError
  const down = (list) => list.filter((d) => d.status === 'offline').length
  const network = [...data.routers.map((r) => ({ ...r, type: 'router' })), ...data.devices]
  const checks = server?.results.filter((r) => r.level !== 'ok') ?? []

  const stats = [
    customers && { label: t('noc.online'), value: customers.online, tone: 'good', to: '/studio/network/services', icon: WifiOutlined, color: 'green' },
    customers && { label: t('noc.offline'), value: customers.offline, tone: customers.offline ? 'warn' : '', to: '/studio/network/services', icon: DisconnectOutlined, color: 'grey' },
    { label: t('noc.devicesDown'), value: `${down(network)} / ${network.length}`, tone: down(network) ? 'bad' : '', icon: ClusterOutlined, color: 'red' },
    onu && { label: t('noc.onuLos'), value: onu.los, tone: onu.los ? 'bad' : '', to: '/studio/network/olt?tab=onus&status=los', icon: ApiOutlined, color: 'pink' },
    onu && { label: t('noc.onuBad'), value: onu.bad, tone: onu.bad ? 'warn' : '', to: '/studio/network/olt?tab=onus&level=bad', icon: WarningOutlined, color: 'orange' },
    tickets && { label: t('noc.tickets'), value: tickets.active, tone: tickets.overdue ? 'bad' : '', to: '/studio/support/tickets', hint: tickets.overdue ? t('noc.overdueN', { n: tickets.overdue }) : null, icon: CustomerServiceOutlined, color: 'blue' },
    field && { label: t('noc.field'), value: field.open, tone: field.overdue ? 'bad' : '', to: '/studio/support/work-orders', hint: field.overdue ? t('noc.overdueN', { n: field.overdue }) : field.working ? t('noc.workingN', { n: field.working }) : null, icon: ToolOutlined, color: 'purple' },
  ]

  const points = data.history.map(([at, online, offline, down_, up]) => ({ label: dayjs.unix(at).format('DD-MM hh:mm A'), online, offline, down: down_, up }))

  return (
    <Row gutter={[12, 12]}>
      <Col span={24}>
        <Tiles items={stats} />
      </Col>

      {data.outages.length > 0 && (
        <Col span={24}>
          <Card size="small" title={<Link to="/studio/support/outages">{t('menu.outages')}</Link>}>
            {data.outages.map((o) => (
              <div key={o.id} style={{ display: 'flex', flexWrap: 'wrap', gap: 8, padding: '4px 0' }}>
                <Tag color={o.kind === 'planned' ? 'blue' : 'red'}>{t(`outage.kinds.${o.kind}`)}</Tag>
                <strong>{o.title}</strong>
                <span>{o.scope_label}</span>
                <span>{t('noc.affectedN', { n: o.affected })}</span>
                <Typography.Text type="secondary">
                  <DateText value={o.starts_at} />
                </Typography.Text>
              </div>
            ))}
          </Card>
        </Col>
      )}

      <Col xs={24} xl={14}>
        <Card size="small" title={t('noc.devices')} style={{ height: '100%' }}>
          {!network.length && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('noc.noDevices')} />}
          {network.map((d) => (
            <div key={`${d.type}${d.id}`} style={{ display: 'flex', gap: 10, padding: '6px 0', alignItems: 'baseline', borderTop: `1px solid ${token.colorSplit}` }}>
              <Badge status={STATE[d.status] ?? 'default'} title={d.status} />
              <div style={{ flex: 1, minWidth: 0 }}>
                <strong>{d.name}</strong> <Typography.Text type="secondary">{t(`noc.types.${d.type}`)}</Typography.Text>
                {d.status === 'offline' && (
                  <div style={{ color: bad, fontSize: 13, overflowWrap: 'anywhere' }}>
                    {d.last_seen_at && (
                      <>
                        {t('noc.lastSeen')}: <DateText value={d.last_seen_at} />{' '}
                      </>
                    )}
                    {d.last_error}
                  </div>
                )}
              </div>
              {d.status === 'online' && (
                <Typography.Text type="secondary" style={{ textAlign: 'right' }}>
                  {d.type === 'router' && [d.cpu_load !== null && `${term('CPU')} ${d.cpu_load}%`, d.memory !== null && `${term('RAM')} ${d.memory}%`, d.online_count !== null && t('noc.usersN', { n: d.online_count })].filter(Boolean).join(' · ')}
                  {d.type === 'olt' && `${term('ONU')} ${d.onu_online ?? 0}/${d.onu_total ?? 0}`}
                  {!['router', 'olt'].includes(d.type) && d.uptime_seconds && duration(d.uptime_seconds, t)}
                </Typography.Text>
              )}
            </div>
          ))}
        </Card>
      </Col>
      <Col xs={24} xl={10}>
        <Card size="small" title={t('dashboard.alerts')} style={{ height: '100%' }}>
          {!data.alerts.length && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('alerts.none')} />}
          {data.alerts.map((a) => (
            <div key={a.id} style={{ display: 'flex', gap: 10, padding: '6px 0' }}>
              {a.severity === 'critical' ? <CloseCircleFilled style={{ color: bad, marginTop: 4 }} /> : <WarningFilled style={{ color: token.colorWarning, marginTop: 4 }} />}
              <div style={{ minWidth: 0, overflowWrap: 'anywhere' }}>
                {a.message}
                <Typography.Text type="secondary" style={{ fontSize: 12, display: 'block' }}>
                  <DateText value={a.opened_at} />
                </Typography.Text>
              </div>
            </div>
          ))}
        </Card>
      </Col>

      {points.length > 1 && customers && (
        <Col xs={24} xl={12}>
          <Card size="small" title={t('noc.customers24')}>
            <LineChart
              points={points}
              series={[
                { key: 'online', name: t('noc.online'), color: DOWN },
                { key: 'offline', name: t('noc.offline'), color: bad },
              ]}
            />
          </Card>
        </Col>
      )}
      {points.some((p) => p.down !== null) && (
        <Col xs={24} xl={12}>
          <Card size="small" title={t('noc.traffic24')}>
            <LineChart
              points={points}
              format={bps}
              series={[
                { key: 'down', name: t('net.download'), color: DOWN },
                { key: 'up', name: t('net.upload'), color: UP },
              ]}
            />
          </Card>
        </Col>
      )}

      {data.ports.length > 0 && (
        <Col xs={24} xl={12}>
          <Card size="small" title={t('noc.ports')}>
            {data.ports.map((p) => (
              <div key={p.id} style={{ display: 'flex', gap: 10, padding: '4px 0' }}>
                <Badge status={p.oper_up === null ? 'default' : p.oper_up ? 'success' : 'error'} />
                <span style={{ flex: 1, minWidth: 0, overflowWrap: 'anywhere' }}>
                  {p.device} · {p.name} {p.alias && `(${p.alias})`}
                </span>
                <Typography.Text type="secondary">{p.in_bps !== null && `↓ ${bps(p.in_bps)} ↑ ${bps(p.out_bps)}`}</Typography.Text>
              </div>
            ))}
          </Card>
        </Col>
      )}

      {(server || backup || logs) && (
        <Col xs={24} xl={12}>
          <Card size="small" title={t('noc.system')}>
            <Line ok={server?.is_current && !checks.length} label={t('noc.server')}>
              {!server ? t('noc.noData') : !server.is_current ? t('health.notRunning') : checks.length ? checks.map((c) => `${t(`health.checks.${c.type}`, c.type)} ${c.target ?? ''} ${c.value ?? ''}`.trim()).join(', ') : t('noc.allOk')}
            </Line>
            {backup && (
              <Line ok={!!backup.last_success_at && !backup.is_stale} label={t('menu.backup')}>
                {backup.last_success_at ? <DateText value={backup.last_success_at} /> : t('noc.noBackup')}
              </Line>
            )}
            {logs && (
              <Line ok={logs.enabled && logs.running && !logs.alerts} label={t('noc.logs')}>
                {!logs.enabled ? t('btrc.off') : !logs.running ? t('btrc.notRunning') : logs.alerts ? t('btrc.hasAlerts', { count: logs.alerts }) : t('noc.allOk')}
              </Line>
            )}
          </Card>
        </Col>
      )}
    </Row>
  )
}

function Line({ ok, label, children }) {
  return (
    <div style={{ display: 'flex', gap: 10, padding: '4px 0' }}>
      <Badge status={ok === undefined ? 'default' : ok ? 'success' : 'error'} />
      <span style={{ minWidth: 90 }}>{label}</span>
      <span style={{ flex: 1, minWidth: 0, overflowWrap: 'anywhere' }}>{children}</span>
    </div>
  )
}
