import { useMemo, useState } from 'react'
import { Alert, Col, DatePicker, Empty, Modal, Row, Select, Skeleton, Space, Statistic, Switch, Tag, Typography } from 'antd'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import LineChart from '@/components/LineChart'
import { useAction } from '@/hooks/useAction'
import { formatBytes } from '@/utils/formatBytes'
import { bps, DOWN, UP } from '@/utils/network'

const URL = '/studio/network/routers'
const AT = 'YYYY-MM-DDTHH:mm:ssZ'

// পর্দায় বিন্দুর লেবেল: ছোট সময়ে ঘড়ি, বড় সময়ে তারিখসহ
const labelOf = (at, step) => dayjs(at).format(step >= 3600 ? 'DD/MM HH:mm' : 'HH:mm')

export default function InterfaceGraph({ router, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const [id, setId] = useState(null)
  const [range, setRange] = useState(() => [dayjs().subtract(6, 'hour'), dayjs()])

  const list = useQuery({
    queryKey: ['studio', 'router-graph-interfaces', router.id],
    queryFn: async () => (await api.get(`${URL}/${router.id}/graph-interfaces`)).data.data,
  })
  const interfaces = list.data?.interfaces ?? []
  const current = interfaces.find((i) => i.id === id) ?? interfaces[0]
  const [from, to] = range ?? []

  const graph = useQuery({
    queryKey: ['studio', 'router-graph', router.id, current?.id, from?.valueOf(), to?.valueOf()],
    queryFn: async () => (await api.get(`${URL}/${router.id}/graph/${current.id}`, { params: { from: from.format(AT), to: to.format(AT) } })).data.data,
    enabled: Boolean(current?.id && from && to),
  })

  const points = useMemo(
    () => (graph.data?.points ?? []).map((p) => ({ label: labelOf(p.at, graph.data.step), down: p.in_avg, up: p.out_avg, downMax: p.in_max, upMax: p.out_max })),
    [graph.data],
  )
  const sum = graph.data?.summary
  const presets = [
    { label: t('net.graph.last6h'), value: [dayjs().subtract(6, 'hour'), dayjs()] },
    { label: t('net.graph.last24h'), value: [dayjs().subtract(24, 'hour'), dayjs()] },
    { label: t('net.graph.last7d'), value: [dayjs().subtract(7, 'day'), dayjs()] },
    { label: t('net.graph.last30d'), value: [dayjs().subtract(30, 'day'), dayjs()] },
  ]

  const toggleWatch = (on) => run(() => api.put(`${URL}/${router.id}/graph/${current.id}/watch`, { watch: on }))

  return (
    <Modal open width={760} title={`${t('net.graph.title')} — ${router.name}`} onCancel={onClose} footer={null}>
      {list.error ? (
        <Alert type="error" showIcon title={apiErrorMessage(list.error)} />
      ) : !list.data ? (
        <Skeleton active />
      ) : interfaces.length === 0 ? (
        <Empty description={t('net.graph.noInterfaces')} />
      ) : (
        <>
          <Row gutter={[12, 12]} align="middle">
            <Col xs={24} md={10}>
              <Select
                value={current?.id}
                onChange={setId}
                showSearch
                optionFilterProp="label"
                style={{ width: '100%' }}
                options={interfaces.map((i) => ({ value: i.id, label: `${i.name}${i.running ? '' : ` (${t('net.notRunning')})`}` }))}
              />
            </Col>
            <Col xs={24} md={14}>
              <DatePicker.RangePicker showTime={{ format: 'HH:mm' }} format="DD-MM-YYYY HH:mm" presets={presets} value={range} onChange={setRange} style={{ width: '100%' }} />
            </Col>
          </Row>
          <Space wrap size={16} style={{ margin: '12px 0' }}>
            {current?.speed_mbps ? <Tag>{bps(current.speed_mbps * 1e6)}</Tag> : null}
            <Space size={8}>
              <Typography.Text type="secondary">{t('net.graph.keep')}</Typography.Text>
              <Switch size="small" checked={Boolean(current?.watch)} disabled={!can('network.manage')} onChange={toggleWatch} />
            </Space>
            <Typography.Text type="secondary">
              {t('net.graph.days', { minute: list.data.days[60], five: list.data.days[300], hour: list.data.days[3600] })}
            </Typography.Text>
          </Space>
          {current && !current.watch && <Alert type="info" showIcon style={{ marginBottom: 12 }} title={t('net.graph.notWatched')} />}
          {graph.error ? (
            <Alert type="error" showIcon title={apiErrorMessage(graph.error)} />
          ) : graph.isFetching && !graph.data ? (
            <Skeleton active />
          ) : !sum ? (
            <Empty description={t('net.graph.none')} />
          ) : (
            <>
              <Row gutter={[12, 12]} style={{ marginBottom: 8 }}>
                <Col xs={12} md={6}>
                  <Statistic title={`${t('net.rx')} · ${t('net.graph.max')}`} value={bps(sum.in_max)} styles={{ content: { color: DOWN, fontSize: 18 } }} />
                </Col>
                <Col xs={12} md={6}>
                  <Statistic title={`${t('net.rx')} · ${t('net.graph.avgMin')}`} value={`${bps(sum.in_avg)} / ${bps(sum.in_min)}`} styles={{ content: { fontSize: 18 } }} />
                </Col>
                <Col xs={12} md={6}>
                  <Statistic title={`${t('net.tx')} · ${t('net.graph.max')}`} value={bps(sum.out_max)} styles={{ content: { color: UP, fontSize: 18 } }} />
                </Col>
                <Col xs={12} md={6}>
                  <Statistic title={`${t('net.tx')} · ${t('net.graph.avgMin')}`} value={`${bps(sum.out_avg)} / ${bps(sum.out_min)}`} styles={{ content: { fontSize: 18 } }} />
                </Col>
              </Row>
              <LineChart
                points={points}
                format={bps}
                height={240}
                ariaLabel={t('net.graph.title')}
                series={[
                  { key: 'downMax', name: `${t('net.rx')} · ${t('net.graph.max')}`, color: '#A5D6A7' },
                  { key: 'upMax', name: `${t('net.tx')} · ${t('net.graph.max')}`, color: '#90CAF9' },
                  { key: 'down', name: t('net.rx'), color: DOWN },
                  { key: 'up', name: t('net.tx'), color: UP },
                ]}
              />
              <Typography.Text type="secondary">
                {t(`net.graph.steps.${graph.data.step}`)} · {t('net.graph.total')}: ↓ {formatBytes(sum.in_bytes)} · ↑ {formatBytes(sum.out_bytes)}
              </Typography.Text>
            </>
          )}
        </>
      )}
    </Modal>
  )
}
