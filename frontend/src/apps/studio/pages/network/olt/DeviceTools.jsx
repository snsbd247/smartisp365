import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, App, Button, Drawer, Empty, Input, Modal, Space, Switch, Table, Tag, Typography } from 'antd'
import { LineChartOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import { useAction } from '@/hooks/useAction'
import { bps } from '@/utils/network'
import { dbm, LEVEL_COLORS, meters } from '@/utils/onu'
import LiveDrawer from '../LiveGraph'
import { term } from '@/utils/bangla'

const URL = '/studio/network/devices'
const small = { size: 'small', pagination: false, scroll: { x: 'max-content' } }

function useDeviceData(device, path, options) {
  return useQuery({ queryKey: ['studio', 'device', device.id, path], queryFn: async () => (await api.get(`${URL}/${device.id}/${path}`)).data.data, retry: false, ...options })
}

// ডিভাইসের পোর্ট, গতি, আর কোনটা বন্ধ হলে জানানো হবে
export function PortsDrawer({ device, manage, onClose }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [live, setLive] = useState(null)
  const [search, setSearch] = useState('')
  const { data, error } = useDeviceData(device, 'ports', { refetchInterval: 30_000 })
  const term = search.trim().toLowerCase()
  return (
    <Drawer open size={860} title={`${t('olt.ports')} — ${device.name}`} onClose={onClose}>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} />}
      <Space wrap style={{ marginBottom: 12 }}>
        <Input.Search allowClear placeholder={t('olt.findPort')} onChange={(e) => setSearch(e.target.value)} style={{ width: 240 }} />
        <Typography.Text type="secondary">{t('olt.watchHelp')}</Typography.Text>
      </Space>
      <Table
        {...small}
        rowKey="id"
        loading={!data && !error}
        dataSource={data?.filter((p) => !term || `${p.name} ${p.alias ?? ''}`.toLowerCase().includes(term))}
        columns={[
          {
            title: t('olt.port'),
            render: (_, p) => (
              <>
                {p.name}
                {p.alias && <div style={{ fontSize: 12, opacity: 0.7 }}>{p.alias}</div>}
              </>
            ),
          },
          { title: t('common.status'), render: (_, p) => <Tag color={p.oper_up ? 'success' : p.watch ? 'error' : 'default'}>{t(p.oper_up ? 'olt.up' : p.admin_up ? 'olt.down' : 'olt.shut')}</Tag> },
          { title: t('olt.speed'), dataIndex: 'speed_mbps', render: (v) => (v ? bps(v * 1e6) : '—') },
          { title: t('net.rx'), dataIndex: 'in_bps', align: 'right', render: (v) => (v === null ? '—' : bps(v)) },
          { title: t('net.tx'), dataIndex: 'out_bps', align: 'right', render: (v) => (v === null ? '—' : bps(v)) },
          { title: t('olt.changed'), dataIndex: 'changed_at', render: (v) => <DateText value={v} /> },
          {
            title: t('olt.watch'),
            render: (_, p) => <Switch size="small" checked={p.watch} disabled={!manage} aria-label={`${t('olt.watch')} ${p.name}`} onChange={(watch) => run(() => api.put(`${URL}/${device.id}/ports/${p.id}`, { watch }))} />,
          },
          { render: (_, p) => <Button size="small" type="text" icon={<LineChartOutlined />} disabled={!p.oper_up} aria-label={`${t('net.live')} ${p.name}`} onClick={() => setLive(p)} /> },
        ]}
      />
      {live && (
        <LiveDrawer
          title={`${t('net.live')} — ${device.name} ${live.name}`}
          url={`${URL}/${device.id}/ports/${live.id}/live`}
          toPoint={(d) => ({ down: d.rx, up: d.tx })}
          names={{ down: t('net.rx'), up: t('net.tx') }}
          onClose={() => setLive(null)}
        />
      )}
    </Drawer>
  )
}

// কোন PON পোর্টে কত ONU, কতটার সমস্যা
export function PonModal({ device, onClose }) {
  const { t } = useTranslation()
  const { data, error } = useDeviceData(device, 'pons')
  return (
    <Modal open width={820} title={`${t('olt.ponPorts')} — ${device.name}`} onCancel={onClose} footer={null}>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} />}
      <Table
        {...small}
        rowKey="port"
        loading={!data && !error}
        dataSource={data}
        columns={[
          { title: t('olt.port'), dataIndex: 'port', render: (port) => <Link to={`/studio/network/olt?${new URLSearchParams({ tab: 'onus', device: device.id, port })}`} onClick={onClose}>{port}</Link> },
          { title: term('ONU'), render: (_, p) => `${p.online} / ${p.total}` },
          { title: t('olt.status.los'), dataIndex: 'los', render: (n) => (n ? <Tag color="error">{n}</Tag> : 0) },
          { title: t('olt.status.dying_gasp'), dataIndex: 'dying_gasp', render: (n) => (n ? <Tag color="warning">{n}</Tag> : 0) },
          { title: t('olt.sum.bad'), dataIndex: 'bad', render: (n) => (n ? <span style={{ color: LEVEL_COLORS.bad, fontWeight: 700 }}>{n}</span> : 0) },
          { title: t('olt.avgRx'), dataIndex: 'avg_rx', render: dbm },
          { title: t('olt.minRx'), dataIndex: 'min_rx', render: dbm },
          { title: t('olt.maxDistance'), dataIndex: 'max_distance', render: (v) => meters(v) ?? '—' },
        ]}
      />
    </Modal>
  )
}

// কোন MAC কোন পোর্টে
export function MacModal({ device, onClose }) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const { data, error, isFetching, refetch } = useDeviceData(device, 'macs', { staleTime: 60_000 })
  const term = search.replace(/[^0-9a-z]/gi, '').toUpperCase()
  const rows = data?.rows.filter((r) => !term || r.mac.replaceAll(':', '').includes(term))
  return (
    <Modal open width={640} title={`${t('olt.macTable')} — ${device.name}`} onCancel={onClose} footer={null}>
      {error ? (
        <Alert type="warning" showIcon title={apiErrorMessage(error)} />
      ) : (
        <>
          <Space wrap style={{ marginBottom: 12 }}>
            <Input.Search allowClear placeholder={t('olt.findMac')} onChange={(e) => setSearch(e.target.value)} style={{ width: 260 }} />
            <Button loading={isFetching} onClick={() => refetch()}>
              {t('olt.readAgain')}
            </Button>
          </Space>
          {data?.more && <Alert type="info" showIcon style={{ marginBottom: 12 }} title={t('olt.macMore')} />}
          <Table
            size="small"
            rowKey={(r) => `${r.mac}${r.vlan}`}
            loading={isFetching}
            dataSource={rows}
            pagination={{ pageSize: 25, showSizeChanger: false, showTotal: (total) => t('common.total', { total }) }}
            locale={{ emptyText: <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('olt.noMacs')} /> }}
            columns={[
              { title: term('MAC'), dataIndex: 'mac' },
              { title: term('VLAN'), dataIndex: 'vlan', render: (v) => v ?? '—' },
              { title: t('olt.port'), dataIndex: 'port' },
            ]}
          />
        </>
      )}
    </Modal>
  )
}

// ব্র্যান্ডের ঘরগুলোতে আসলে কী আসে; না মিললে OID খুঁজে বের করা
export function ProbeModal({ device, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { data, error, isFetching, refetch } = useDeviceData(device, 'probe', { staleTime: Infinity })
  const [walk, setWalk] = useState({ oid: '1.3.6.1.2.1.1' })
  async function run(oid) {
    if (!oid.trim()) return
    setWalk({ oid, busy: true })
    try {
      setWalk({ oid, rows: (await api.post(`${URL}/${device.id}/walk`, { oid })).data.data })
    } catch (e) {
      setWalk({ oid })
      message.error(apiErrorMessage(e))
    }
  }
  return (
    <Modal open width={960} title={`${t('olt.probe')} — ${device.name}`} onCancel={onClose} footer={null}>
      <Typography.Paragraph type="secondary">{t('olt.probeHelp')}</Typography.Paragraph>
      {error && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={apiErrorMessage(error)} />}
      <Table
        {...small}
        rowKey="oid"
        loading={isFetching}
        dataSource={data}
        columns={[
          { title: t('olt.field'), dataIndex: 'field', render: (f) => t(`olt.fields.${f}`) },
          { title: term('OID'), dataIndex: 'oid', render: (v) => <Typography.Text copyable style={{ fontSize: 12 }}>{v}</Typography.Text> },
          {
            title: t('olt.found'),
            render: (_, r) =>
              r.error ? (
                <Typography.Text type="danger">{r.error}</Typography.Text>
              ) : r.rows.length === 0 ? (
                <Typography.Text type="secondary">{t('olt.nothing')}</Typography.Text>
              ) : (
                r.rows.map((x) => (
                  <div key={x.index} style={{ fontSize: 12 }}>
                    <code>{x.index}</code>: {x.raw} → <b>{x.value || '—'}</b>
                  </div>
                ))
              ),
          },
        ]}
      />
      <Button style={{ margin: '12px 0 24px' }} loading={isFetching} onClick={() => refetch()}>
        {t('olt.readAgain')}
      </Button>
      <Typography.Title level={5}>{t('olt.walk')}</Typography.Title>
      <Input.Search defaultValue={walk.oid} enterButton={t('olt.walkGo')} loading={walk.busy} onSearch={run} maxLength={200} aria-label={term('OID')} />
      {walk.rows && (
        <pre style={{ marginTop: 12, maxHeight: 320, overflow: 'auto', fontSize: 12 }}>{walk.rows.length ? walk.rows.map((r) => `${r.oid} = ${r.value}`).join('\n') : t('olt.nothing')}</pre>
      )}
    </Modal>
  )
}
