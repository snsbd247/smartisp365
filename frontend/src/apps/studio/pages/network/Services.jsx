import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Alert, App, Button, Card, DatePicker, Empty, Input, InputNumber, Select, Space, Table, Tabs, Tag, Typography } from 'antd'
import { ClockCircleOutlined, CloseCircleOutlined, ClusterOutlined, DisconnectOutlined, DownloadOutlined, QuestionCircleOutlined, SearchOutlined, WifiOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import OnlineTag from '@/components/OnlineTag'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useFilters } from '@/hooks/useFilters'
import Tiles from '@/components/Tiles'
import { download } from '@/utils/download'
import { formatBytes } from '@/utils/formatBytes'
import { duration, traffic } from '@/utils/network'
import { rangeOf } from '@/utils/range'
import CustomerCell from '../billing/CustomerCell'
import { CONNECTION_TYPES } from '../customers/constants'
import { RouterSelect, SyncTag } from './shared'
import { term } from '@/utils/bangla'

const TABS = ['online', 'history', 'usage', 'sync', 'audit']

// Studio → নেটওয়ার্ক → PPPoE / Hotspot / DHCP / Static
export default function Services() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const tab = TABS.includes(params.get('tab')) ? params.get('tab') : 'online'
  const router = params.get('router') ? Number(params.get('router')) : undefined
  const { data } = useQuery({ queryKey: ['studio', 'network-summary'], queryFn: async () => (await api.get('/studio/network/summary')).data.data, refetchInterval: 60_000 })
  const go = (next) => setParams(next, { replace: true })
  const cards = data && [
    { key: 'online', icon: WifiOutlined, color: 'green', onClick: () => go({ tab: 'online' }) },
    { key: 'offline', icon: DisconnectOutlined, color: 'grey', to: '/studio/customers?online=0' },
    { key: 'unknown', icon: QuestionCircleOutlined, color: 'purple', onClick: () => go({ tab: 'online', unknown: '1' }) },
    { key: 'pending', icon: ClockCircleOutlined, color: 'orange', onClick: () => go({ tab: 'sync', state: 'pending' }) },
    { key: 'failed', icon: CloseCircleOutlined, color: 'red', tone: data.failed ? 'bad' : '', onClick: () => go({ tab: 'sync', state: 'failed' }) },
    { key: 'no_router', icon: ClusterOutlined, color: 'blue', onClick: () => go({ tab: 'sync', state: 'no_router' }) },
  ]
  return (
    <>
      <PageHeader title={t('net.servicesTitle')} />
      {cards && <Tiles items={cards.map((c) => ({ ...c, label: t(`net.sum.${c.key}`), value: data[c.key] }))} />}
      <Tabs
        activeKey={tab}
        destroyOnHidden
        onChange={(key) => go({ tab: key })}
        items={[
          { key: 'online', label: t('net.tabs.online'), children: <Sessions state="online" router={router} startUnknown={params.get('unknown') === '1'} key={params.get('unknown')} /> },
          { key: 'history', label: t('net.tabs.history'), children: <Sessions state="history" router={router} /> },
          { key: 'usage', label: t('net.tabs.usage'), children: <Usage /> },
          { key: 'sync', label: t('net.tabs.sync'), children: <Sync router={router} start={params.get('state') || 'failed'} key={params.get('state')} /> },
          { key: 'audit', label: t('net.tabs.audit'), children: <Audit router={router} onRouter={(id) => go({ tab: 'audit', ...(id && { router: id }) })} /> },
        ]}
      />
    </>
  )
}

function Sessions({ state, router, startUnknown = false }) {
  const { t } = useTranslation()
  const [f, setF, view] = useFilters(router || startUnknown ? null : `sessions-${state}`, { router_id: router, unknown: startUnknown ? 1 : undefined })
  const set = (changes) => setF((old) => ({ ...old, ...changes }))
  const history = state === 'history'
  return (
    <DataTable
      title={t(`net.tabs.${state}`)}
      url="/studio/network/sessions"
      queryKey={['studio', 'network-sessions', state]}
      filters={{ state, ...f }}
      view={view}
      refetchInterval={history ? undefined : 60_000}
      toolbar={
        <>
          <Input.Search allowClear placeholder={t('net.searchSession')} style={{ width: 280 }} defaultValue={f.search} onSearch={(search) => set({ search: search.trim() })} />
          <RouterSelect aria-label={t('net.router')} value={f.router_id} onChange={(router_id) => set({ router_id })} />
          <Select allowClear placeholder={t('common.type')} style={{ width: 130 }} value={f.type} onChange={(type) => set({ type })} options={CONNECTION_TYPES.map((value) => ({ value, label: t(`pkg.types.${value}`) }))} />
          {history ? (
            <DatePicker.RangePicker format="DD-MM-YYYY" value={rangeOf(f)} onChange={(range) => set({ from: range?.[0].format('YYYY-MM-DD'), to: range?.[1].format('YYYY-MM-DD') })} />
          ) : (
            <Select
              style={{ width: 210 }}
              aria-label={t('net.whichUsers')}
              value={f.unknown ? 'unknown' : 'all'}
              onChange={(v) => set({ unknown: v === 'unknown' ? 1 : undefined })}
              options={[
                { value: 'all', label: t('net.everyone') },
                { value: 'unknown', label: t('net.sum.unknown') },
              ]}
            />
          )}
        </>
      }
      columns={[
        {
          title: t('cust.username'),
          dataIndex: 'name',
          render: (name, s) => (
            <>
              <strong className="latin">{name}</strong>
              <div style={{ fontSize: 12 }}>{t(`pkg.types.${s.type}`)}</div>
            </>
          ),
        },
        { title: t('dashboard.customer'), key: 'customer', render: (_, s) => (s.voucher ? <Tag>{t('net.voucher')}</Tag> : s.customer ? <CustomerCell customer={s.customer} /> : <Tag color="warning">{t('net.notInSoftware')}</Tag>) },
        {
          title: term('IP / MAC'),
          dataIndex: 'ip',
          render: (ip, s) => (
            <>
              {ip || '—'}
              <div style={{ fontSize: 12 }}>{s.mac}</div>
            </>
          ),
        },
        { title: t('net.router'), dataIndex: 'router' },
        { title: t('net.startedAt'), dataIndex: 'started_at', render: (v) => <DateText value={v} /> },
        history && { title: t('net.endedAt'), dataIndex: 'ended_at', render: (v) => (v ? <DateText value={v} /> : <OnlineTag online />) },
        { title: t('net.duration'), dataIndex: 'seconds', render: (v) => duration(v, t) },
        { title: t('net.data'), key: 'data', render: (_, s) => <span style={{ whiteSpace: 'nowrap' }}>{traffic(s.bytes_up, s.bytes_down)}</span> },
      ].filter(Boolean)}
    />
  )
}

function Usage() {
  const { t } = useTranslation()
  const [f, setF, view] = useFilters('usage', { from: dayjs().startOf('month').format('YYYY-MM-DD'), to: dayjs().format('YYYY-MM-DD') })
  const set = (changes) => setF((old) => ({ ...old, ...changes }))
  return (
    <DataTable
      title={t('net.tabs.usage')}
      url="/studio/network/usage"
      queryKey={['studio', 'network-usage']}
      filters={f}
      view={view}
      toolbar={
        <>
          <DatePicker.RangePicker allowClear={false} format="DD-MM-YYYY" value={[dayjs(f.from), dayjs(f.to)]} onChange={(range) => set({ from: range[0].format('YYYY-MM-DD'), to: range[1].format('YYYY-MM-DD') })} />
          <RouterSelect aria-label={t('net.router')} value={f.router_id} onChange={(router_id) => set({ router_id })} />
          <InputNumber min={0} placeholder={t('net.minGb')} suffix={term('GB')} style={{ width: 170 }} onChange={(min_gb) => set({ min_gb })} />
        </>
      }
      columns={[
        { title: t('dashboard.customer'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
        {
          title: t('cust.username'),
          dataIndex: 'username',
          render: (v, r) => (
            <Space>
              <OnlineTag online={r.is_online} dot />
              {v || '—'}
            </Space>
          ),
        },
        { title: t('cust.package'), dataIndex: 'package' },
        { title: t('net.download'), dataIndex: 'down', align: 'right', render: formatBytes },
        { title: t('net.upload'), dataIndex: 'up', align: 'right', render: formatBytes },
        { title: t('net.total'), dataIndex: 'total', align: 'right', render: (v) => <strong>{formatBytes(v)}</strong> },
        { title: t('net.perDay'), key: 'avg', align: 'right', render: (_, r) => formatBytes(r.total / Math.max(1, r.days)) },
      ]}
    />
  )
}

function Sync({ router, start }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const [f, setF, view] = useFilters(start || router ? null : 'network-services', { state: start, router_id: router })
  const set = (changes) => setF((old) => ({ ...old, ...changes }))
  return (
    <DataTable
      title={t('net.tabs.sync')}
      url="/studio/network/sync"
      queryKey={['studio', 'network-sync']}
      filters={f}
      view={view}
      refetchInterval={30_000}
      toolbar={
        <>
          <Select style={{ width: 220 }} aria-label={t('common.status')} value={f.state} onChange={(state) => set({ state })} options={['failed', 'pending', 'skipped', 'no_router'].map((value) => ({ value, label: t(`net.syncStates.${value}`) }))} />
          {f.state !== 'no_router' && <RouterSelect aria-label={t('net.router')} value={f.router_id} onChange={(router_id) => set({ router_id })} />}
          <Input.Search allowClear placeholder={t('common.search')} style={{ width: 240 }} defaultValue={f.search} onSearch={(search) => set({ search: search.trim() })} />
          <Typography.Text type="secondary" style={{ flexBasis: '100%' }}>
            {t(`net.syncStateHelp.${f.state}`)}
          </Typography.Text>
        </>
      }
      columns={[
        { title: t('dashboard.customer'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
        { title: t('cust.username'), key: 'name', render: (_, s) => s.username || s.ip_address || s.mac_address || '—' },
        { title: t('common.type'), dataIndex: 'connection_type', render: (v) => t(`pkg.types.${v}`) },
        { title: t('cust.package'), dataIndex: 'package' },
        { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} /> },
        { title: t('net.router'), dataIndex: 'router', render: (v) => v || '—' },
        { title: t('net.reason'), dataIndex: 'sync_error', render: (v, s) => (v ? <Typography.Text type="danger">{v}</Typography.Text> : <SyncTag status={s.sync_status} />) },
        can('customers.manage') &&
          ['failed', 'skipped'].includes(f.state) && {
            title: '',
            key: 'actions',
            render: (_, s) => (
              <Button size="small" onClick={() => run(() => api.post(`/studio/services/${s.id}/resync`))}>
                {t('net.sendAgain')}
              </Button>
            ),
          },
      ].filter(Boolean)}
    />
  )
}

const KIND_COLORS = { running: 'error', router_only: 'warning', software_only: 'warning', stopped: 'error', profile: 'processing', password: 'processing', unlinked: 'default' }

// PPPoE audit: বাটন চাপলে রাউটার থেকে পুরো তালিকা এনে মেলায় (শুধু পড়ে)
function Audit({ router, onRouter }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message } = App.useApp()
  const { confirm } = useAction()
  const manage = can('network.manage')
  const [kind, setKind] = useState(null)
  const [picked, setPicked] = useState([])
  const { data, error, isFetching, refetch } = useQuery({
    queryKey: ['studio', 'router-audit', router],
    queryFn: async () => (await api.get(`/studio/network/routers/${router}/audit`)).data.data,
    enabled: !!router,
    retry: false,
    staleTime: Infinity,
  })
  const counts = (data?.rows ?? []).reduce((all, r) => ({ ...all, [r.kind]: (all[r.kind] ?? 0) + 1 }), {})
  const rows = data?.rows.filter((r) => !kind || r.kind === kind) ?? []
  const ids = rows.filter((r) => picked.includes(r.key) && r.service).map((r) => r.service.id)
  const unlinked = data?.rows.filter((r) => r.service && !r.service.linked).map((r) => r.service.id) ?? []
  const fix = (action, service_ids) =>
    confirm({
      title: t(`net.fix.${action}`, { n: service_ids.length }),
      content: t(`net.fixHelp.${action}`),
      danger: action === 'push',
      request: () => api.post(`/studio/network/routers/${router}/audit`, { action, service_ids }),
      onDone: () => setPicked([]),
    })
  return (
    <Card styles={{ body: { padding: 16 } }}>
      <Space wrap style={{ marginBottom: 16 }}>
        <RouterSelect all={false} value={router} onChange={onRouter} />
        <Button type="primary" icon={<SearchOutlined />} disabled={!router} loading={isFetching} onClick={() => refetch()}>
          {t('net.auditRun')}
        </Button>
        {manage && router && (
          <Button icon={<DownloadOutlined />} onClick={() => download(`/studio/network/routers/${router}/audit/export`).catch((e) => message.error(apiErrorMessage(e)))}>
            {t('net.auditExport')}
          </Button>
        )}
        {manage && unlinked.length > 0 && <Button onClick={() => fix('link', unlinked)}>{t('net.linkAll', { n: unlinked.length })}</Button>}
        {manage && ids.length > 0 && (
          <Button danger disabled={data.mode !== 'control'} title={data.mode !== 'control' ? t('net.monitorOnly') : undefined} onClick={() => fix('push', ids)}>
            {t('net.pushPicked', { n: ids.length })}
          </Button>
        )}
      </Space>
      {!router && <Empty description={t('net.auditHelp')} />}
      {error && <Alert type="error" showIcon title={apiErrorMessage(error)} />}
      {data && !error && (
        <>
          <Space wrap style={{ marginBottom: 12 }}>
            <Typography.Text>{t('net.auditSummary', { router: data.router_users, software: data.software_users, matched: data.matched })}</Typography.Text>
            <Tag.CheckableTag checked={!kind} onChange={() => setKind(null)}>
              {t('net.everyone')} ({data.rows.length})
            </Tag.CheckableTag>
            {Object.entries(counts).map(([key, n]) => (
              <Tag.CheckableTag key={key} checked={kind === key} onChange={(on) => setKind(on ? key : null)}>
                {t(`net.kinds.${key}`)} ({n})
              </Tag.CheckableTag>
            ))}
          </Space>
          {data.rows.length === 0 ? (
            <Alert type="success" showIcon title={t('net.auditClean')} />
          ) : (
            <Table
              rowKey="key"
              size="middle"
              scroll={{ x: 'max-content' }}
              dataSource={rows}
              rowSelection={manage ? { selectedRowKeys: picked, onChange: setPicked, getCheckboxProps: (r) => ({ disabled: !r.service }) } : undefined}
              pagination={{ showSizeChanger: true, defaultPageSize: 25, showTotal: (total) => t('common.total', { total }) }}
              columns={[
                { title: t('cust.username'), dataIndex: 'name', render: (v) => <strong>{v}</strong> },
                { title: t('net.problem'), dataIndex: 'kind', render: (v) => <Tag color={KIND_COLORS[v]}>{t(`net.kinds.${v}`)}</Tag> },
                { title: t('dashboard.customer'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
                { title: t('net.inSoftware'), dataIndex: 'service', render: (s) => (s ? <Space size={4}><StatusTag status={s.status} />{s.package}</Space> : '—') },
                {
                  title: t('net.inRouter'),
                  dataIndex: 'router',
                  render: (r) => (r ? <Space size={4}><StatusTag status={r.disabled ? 'disabled' : 'active'} />{r.profile}</Space> : '—'),
                },
                { title: t('net.comment'), key: 'comment', render: (_, r) => r.router?.comment || '—' },
              ]}
            />
          )}
        </>
      )}
    </Card>
  )
}
