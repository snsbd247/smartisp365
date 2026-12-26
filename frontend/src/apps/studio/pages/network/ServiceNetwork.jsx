import { useState } from 'react'
import { Alert, Button, Collapse, Descriptions, Space, Spin, Table, Tag, Typography } from 'antd'
import { LineChartOutlined, ReloadOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import LineChart from '@/components/LineChart'
import OnlineTag from '@/components/OnlineTag'
import { useAction } from '@/hooks/useAction'
import { formatBytes } from '@/utils/formatBytes'
import { DOWN, duration, traffic, UP } from '@/utils/network'
import LiveDrawer from './LiveGraph'
import { SyncTag } from './shared'

// প্রোফাইল → কানেকশন কার্ডের ভেতরে: অনলাইন, রাউটারের অবস্থা, লাইভ গতি, ব্যবহার ও IP এর ইতিহাস
export default function ServiceNetwork({ service }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run, confirm } = useAction()
  const [live, setLive] = useState(false)
  const { data } = useQuery({
    queryKey: ['studio', 'service-network', service.id],
    queryFn: async () => (await api.get(`/studio/services/${service.id}/network`)).data.data,
    enabled: !!service.router_id,
    refetchInterval: 60_000,
  })
  const name = service.username || service.ip_address || service.package
  if (!service.router_id) return <Alert type="info" showIcon style={{ marginTop: 12 }} title={t('net.noRouterOnService')} />
  if (!data) return <Spin style={{ marginTop: 12 }} />

  const total = data.usage.reduce((sum, d) => ({ up: sum.up + d.up, down: sum.down + d.down }), { up: 0, down: 0 })
  const manage = can('customers.manage') && data.router?.mode === 'control'
  const kickable = ['pppoe', 'hotspot'].includes(service.connection_type)

  return (
    <div style={{ marginTop: 12 }}>
      {data.sync_status === 'failed' && (
        <Alert
          type="error"
          showIcon
          style={{ marginBottom: 12 }}
          title={t('net.syncFailedHere')}
          description={data.sync_error}
          action={manage && <Button size="small" onClick={() => run(() => api.post(`/studio/services/${service.id}/resync`))}>{t('common.retry')}</Button>}
        />
      )}
      {data.rejected_at && !data.is_online && (
        <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={<>{t('net.rejected')}: <DateText value={data.rejected_at} /></>} description={t('net.rejectedHelp')} />
      )}
      <Descriptions
        size="small"
        column={{ xs: 1, md: 2, xl: 3 }}
        items={[
          { key: 'line', label: t('net.line'), children: <OnlineTag online={data.is_online} /> },
          {
            key: 'since',
            label: t(data.session ? 'net.onlineFor' : 'net.lastOnline'),
            children: data.session ? duration(data.session.seconds, t) : data.last_online_at ? <DateText value={data.last_online_at} /> : t('net.never'),
          },
          { key: 'ip', label: t('net.currentIp'), children: [data.session?.ip ?? data.last_ip, data.session?.mac ?? data.last_mac].filter(Boolean).join(' · ') || '—' },
          {
            key: 'router',
            label: t('net.router'),
            children: (
              <Space size={4} wrap>
                {data.router?.name ?? '—'}
                {data.router?.status === 'offline' && <Tag color="error">{t('net.status.offline')}</Tag>}
                <SyncTag status={data.sync_status} />
              </Space>
            ),
          },
          { key: 'session', label: t('net.thisSession'), children: data.session ? traffic(data.session.bytes_up, data.session.bytes_down) : '—' },
          { key: 'usage', label: t('net.usage30'), children: traffic(total.up, total.down) },
        ]}
      />
      <Space wrap style={{ margin: '8px 0' }}>
        <Button icon={<LineChartOutlined />} onClick={() => setLive(true)}>
          {t('net.live')}
        </Button>
        {manage && kickable && (
          <Button
            icon={<ReloadOutlined />}
            onClick={() => confirm({ title: t('net.kickConfirm', { name }), content: t('net.kickHelp'), danger: false, okText: t('net.kick'), request: () => api.post(`/studio/services/${service.id}/kick`) })}
          >
            {t('net.kick')}
          </Button>
        )}
      </Space>
      <Collapse
        size="small"
        items={[
          {
            key: 'usage',
            label: t('net.usageGraph'),
            children:
              total.up + total.down > 0 ? (
                <LineChart
                  points={data.usage.map((d) => ({ label: dayjs(d.date).format('DD-MM'), up: d.up, down: d.down }))}
                  format={formatBytes}
                  series={[
                    { key: 'down', name: t('net.download'), color: DOWN },
                    { key: 'up', name: t('net.upload'), color: UP },
                  ]}
                />
              ) : (
                <Typography.Text type="secondary">{t('net.noUsage')}</Typography.Text>
              ),
          },
          {
            key: 'ips',
            label: `${t('net.ipHistory')} (${data.ips.length})`,
            children: (
              <Table
                size="small"
                rowKey="id"
                pagination={false}
                scroll={{ x: 'max-content' }}
                dataSource={data.ips}
                locale={{ emptyText: t('net.noFixedIp') }}
                columns={[
                  { title: t('cust.ip'), dataIndex: 'ip_address' },
                  { title: t('cust.mac'), dataIndex: 'mac_address', render: (v) => v || '—' },
                  { title: t('net.from'), dataIndex: 'from', render: (v) => <DateText value={v} /> },
                  { title: t('net.to'), dataIndex: 'to', render: (v) => (v ? <DateText value={v} /> : t('net.running')) },
                ]}
              />
            ),
          },
        ]}
      />
      {live && <LiveDrawer title={`${t('net.live')} — ${name}`} url={`/studio/services/${service.id}/live`} toPoint={(d) => ({ up: d.up, down: d.down, online: d.online })} onClose={() => setLive(false)} />}
    </div>
  )
}
