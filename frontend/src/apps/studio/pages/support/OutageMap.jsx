import { useMemo, useState } from 'react'
import { Alert, Card, Empty, Segmented, Space, Spin, Tag, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateText from '@/components/DateText'
import LeafletMap from '@/components/gis/LeafletMap'

// চলমান সমস্যার ম্যাপ: আক্রান্ত কাস্টমারদের বিন্দু, সমস্যা বাছলে শুধু সেটির কাস্টমার
export default function OutageMap() {
  const { t } = useTranslation()
  const [pick, setPick] = useState(0) // ০ = সব
  const { data, isPending } = useQuery({
    queryKey: ['studio', 'outages', 'map'],
    queryFn: async () => (await api.get('/studio/outages/map')).data.data,
  })

  const outages = useMemo(() => data?.outages ?? [], [data])
  const byId = useMemo(() => new Map(outages.map((o) => [o.id, o])), [outages])
  const points = useMemo(
    () =>
      (data?.points ?? [])
        .filter((p) => !pick || p.outages.includes(pick))
        .map((p) => ({ ...p, state: p.outages.some((id) => byId.get(id)?.kind === 'fault') ? 'offline' : 'suspended' })),
    [data, pick, byId],
  )
  const focus = useMemo(() => ({ bounds: points.map((p) => [p.lat, p.lng]), key: `${pick}:${points.length}` }), [points, pick])
  const labels = useMemo(
    () => ({ customer: (c) => c.outages.map((id) => byId.get(id)?.title).filter(Boolean).join(' · ') }),
    [byId],
  )

  if (isPending) return <Spin />
  if (!outages.length) return <Empty description={t('outage.noOpen')} />

  const missing = (data.total ?? 0) - (data.points?.length ?? 0)
  return (
    <Space direction="vertical" size="middle" style={{ width: '100%' }}>
      <Segmented
        value={pick}
        onChange={setPick}
        options={[
          { value: 0, label: t('outage.allOpen', { n: outages.length }) },
          ...outages.map((o) => ({ value: o.id, label: `${o.title} (${o.affected})` })),
        ]}
      />
      {pick > 0 && byId.get(pick) && <OutageNote outage={byId.get(pick)} />}
      {missing > 0 && <Alert type="warning" showIcon title={t('outage.noPlace', { n: missing })} />}
      <Card styles={{ body: { padding: 0 } }}>
        <LeafletMap settings={data.settings} customers={points} focus={focus} labels={labels} height={520} />
      </Card>
      <Typography.Text type="secondary">{t('outage.located', { n: points.length })}</Typography.Text>
    </Space>
  )
}

function OutageNote({ outage }) {
  const { t } = useTranslation()
  return (
    <Alert
      type={outage.kind === 'planned' ? 'info' : 'error'}
      showIcon
      title={
        <>
          {outage.title} <Tag>{`${t(`outage.scopes.${outage.scope_type}`)}: ${outage.scope_label}`}</Tag>
        </>
      }
      description={
        <>
          <DateText value={outage.starts_at} />
          {outage.expected_at && <> · {t('outage.expected')}: <DateText value={outage.expected_at} /></>}
          {outage.message && <div>{outage.message}</div>}
        </>
      }
    />
  )
}
