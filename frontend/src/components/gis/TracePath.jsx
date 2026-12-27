import { Alert, Descriptions, Empty, Result, Skeleton, Space, Tag, Timeline, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import OnuSignal, { OnuStatus } from '@/components/OnuSignal'
import CoreDot from './CoreDot'
import { NODE_COLORS, STATE_COLORS, distance } from './constants'
import { useTrace } from './useGisMap'
import { term } from '@/utils/bangla'

// কাস্টমার থেকে OLT পর্যন্ত লাইনের রাস্তা (Studio এর ম্যাপ, কাস্টমারের প্রোফাইল ও স্টাফ অ্যাপ)
export default function TracePath({ url, hint = true }) {
  const { t } = useTranslation()
  const { data, error } = useTrace(url)
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />
  if (data.end === 'none') return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={<>{t('gis.notJoined')}{hint && <div>{t('gis.notJoinedHelp')}</div>}</>} />

  const diff = data.expected_rx != null && data.onu?.rx_power != null && data.onu.status === 'online' ? data.onu.rx_power - data.expected_rx : null
  return (
    <Space orientation="vertical" size={12} style={{ width: '100%' }}>
      {data.problems.map((p, i) => (
        <Alert key={i} type={['pon_mismatch', 'cable_planned'].includes(p.type) ? 'warning' : 'error'} showIcon title={t(`gis.problems.${p.type}`, { name: p.name })} />
      ))}
      {diff !== null && diff < -3 && <Alert type="warning" showIcon title={t('gis.signalLow', { n: Math.abs(diff).toFixed(1) })} description={t('gis.signalLowHelp')} />}
      <Descriptions
        size="small"
        column={1}
        items={[
          { key: 'l', label: t('gis.fiberLength'), children: distance(data.meters) },
          { key: 'd', label: t('gis.loss'), children: `${data.loss} ${term('dB')}` },
          data.expected_rx !== null && { key: 'e', label: t('gis.expected'), children: `${data.expected_rx} ${term('dBm')}` },
          data.onu && { key: 'o', label: t('gis.realSignal'), children: <Space size={8} wrap><OnuStatus status={data.onu.status} /><OnuSignal onu={data.onu} strong /></Space> },
        ].filter(Boolean)}
      />
      <Timeline
        items={[
          { color: STATE_COLORS[data.state], content: <><Typography.Text strong>{`${data.customer.code} ${data.customer.name}`}</Typography.Text> <Tag color={STATE_COLORS[data.state]}>{t(`gis.states.${data.state}`)}</Tag></> },
          ...data.steps.map((s) => ({ color: s.type === 'node' ? NODE_COLORS[s.node_type] : 'gray', content: <Step step={s} /> })),
        ]}
      />
    </Space>
  )
}

function Step({ step: s }) {
  const { t } = useTranslation()
  if (s.type === 'node') return <><Typography.Text strong>{s.name}</Typography.Text> <Typography.Text type="secondary">{t(`gis.types.${s.node_type}`)}</Typography.Text></>
  if (s.type === 'splitter') return <>{s.name} <Tag>1:{s.ratio}</Tag>{t('gis.portN', { n: s.port })} <Typography.Text type="secondary">−{s.loss} {term('dB')}</Typography.Text></>
  if (s.type === 'pon') return <><Typography.Text strong>{s.name}</Typography.Text> <Tag color="blue">PON {s.port}</Tag></>
  return (
    <>
      {s.name} · {t('gis.coreN', { n: s.number })} (<CoreDot number={s.number} tubes={s.core_count > 12} withName />) <Typography.Text type="secondary">{distance(s.meters)}</Typography.Text>
    </>
  )
}
